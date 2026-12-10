<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\Input;

use Piwik\Container\StaticContainer;
use Piwik\Exception\NoPrivilegesException;
use Piwik\Exception\ThingNotFoundException;
use Piwik\NoAccessException;
use Piwik\Plugins\TagManager\Access\Capability\PublishLiveContainer;
use Piwik\Plugins\TagManager\Access\Capability\TagManagerWrite;
use Piwik\Plugins\TagManager\Access\Capability\UseCustomTemplates;
use Piwik\Plugins\TagManager\Dao\ContainerReleaseDao;
use Piwik\Plugins\TagManager\Dao\ContainerVersionsDao;
use Piwik\Plugins\TagManager\Model\Environment;
use Piwik\Piwik;
use Piwik\Plugins\TagManager\SystemSettings;
use Piwik\Site;

class AccessValidator
{
    /**
     * @var SystemSettings
     */
    private $settings;

    /**
     * @var ContainerReleaseDao|null
     */
    private $containerReleaseDao;

    /**
     * @var ContainerVersionsDao|null
     */
    private $containerVersionsDao;

    /**
     * The revision of each container version looked up so far, by "idSite/idContainer/idContainerVersion". A version
     * keeps its revision once created, so this saves a query for every further change to it in the same request.
     *
     * @var array<string, int>
     */
    private $versionRevisions = [];

    /**
     * @var bool
     */
    private $skipCustomTemplatesCapabilityCheck = false;

    public function __construct(
        SystemSettings $settings,
        ?ContainerReleaseDao $containerReleaseDao = null,
        ?ContainerVersionsDao $containerVersionsDao = null
    ) {
        $this->settings = $settings;
        $this->containerReleaseDao = $containerReleaseDao;
        $this->containerVersionsDao = $containerVersionsDao;
    }

    public function runWithoutCustomTemplatesCapabilityCheck(callable $callback)
    {
        $previous = $this->skipCustomTemplatesCapabilityCheck;
        $this->skipCustomTemplatesCapabilityCheck = true;
        try {
            return $callback();
        } finally {
            $this->skipCustomTemplatesCapabilityCheck = $previous;
        }
    }

    public function checkViewPermission($idSite)
    {
        $this->checkSiteExists($idSite);
        Piwik::checkUserHasViewAccess($idSite);
        $this->checkUserHasTagManagerAccess($idSite);
    }

    public function checkWriteCapability($idSite)
    {
        $this->checkSiteExists($idSite);
        Piwik::checkUserHasCapability($idSite, TagManagerWrite::ID);
        $this->checkUserHasTagManagerAccess($idSite);
    }

    public function checkPublishLiveEnvironmentCapability($idSite)
    {
        $this->checkSiteExists($idSite);
        Piwik::checkUserHasCapability($idSite, PublishLiveContainer::ID);
        $this->checkUserHasTagManagerAccess($idSite);
    }

    public function checkUseCustomTemplatesCapability($idSite)
    {
        if ($this->skipCustomTemplatesCapabilityCheck) {
            return;
        }

        $this->checkSiteExists($idSite);

        if ($this->settings->restrictCustomTemplates->getValue() === SystemSettings::CUSTOM_TEMPLATES_SUPERUSER) {
            Piwik::checkUserHasSuperUserAccess();
        } else {
            // no need to check for === disabled as it will be automatically checked because in this case we remove
            // disabled tags/triggers/...

            Piwik::checkUserHasCapability($idSite, UseCustomTemplates::ID);
        }
    }

    public function checkUserHasTagManagerAccess($idSite): void
    {
        // If the user has access, return before the exception is thrown
        if (StaticContainer::get(SystemSettings::class)->doesCurrentUserHaveTagManagerAccess(intval($idSite))) {
            return;
        }

        $minimumRole = StaticContainer::get(SystemSettings::class)->restrictTagManagerAccess->getValue();
        $message = Piwik::translate('General_ExceptionPrivilegeAccessWebsite', ["'{$minimumRole}'", $idSite]);
        if (Piwik::isUserIsAnonymous()) {
            throw new NoAccessException($message);
        }

        throw new NoPrivilegesException($message, 403);
    }

    public function hasUseCustomTemplatesCapability($idSite)
    {
        try {
            $this->checkUseCustomTemplatesCapability($idSite);
        } catch (\Exception $e) {
            return false;
        }
        return true;
    }

    public function hasPublishLiveEnvironmentCapability($idSite)
    {
        try {
            $this->checkPublishLiveEnvironmentCapability($idSite);
        } catch (\Exception $e) {
            return false;
        }
        return true;
    }

    public function hasWriteCapability($idSite)
    {
        try {
            $this->checkWriteCapability($idSite);
        } catch (\Exception $e) {
            return false;
        }
        return true;
    }

    public function checkSiteExists($idSite)
    {
        new Site($idSite);
    }

    /**
     * Checks the current user may change the tags, triggers and variables of the given container version.
     *
     * Anyone with write access may change the draft. Any other version, eg one released to staging or a version
     * that may later be published or rolled back to, requires what changing the version itself requires (see
     * updateContainerVersion() and publishContainerVersion()). A version released to live requires the capability
     * to publish to live.
     */
    public function checkWriteCapabilityForContainerVersion($idSite, $idContainer, $idContainerVersion)
    {
        if ($this->hasPublishLiveEnvironmentCapability($idSite)) {
            return;
        }

        $releases = $this->getContainerReleaseDao()->getReleasesForContainerVersion($idSite, $idContainer, $idContainerVersion);
        foreach ($releases as $release) {
            if ($release['environment'] === Environment::ENVIRONMENT_LIVE) {
                $this->checkPublishLiveEnvironmentCapability($idSite);
            }
        }

        if ($this->getVersionRevision($idSite, $idContainer, $idContainerVersion) !== ContainerVersionsDao::REVISION_DRAFT) {
            $this->checkUseCustomTemplatesCapability($idSite);
        }
    }

    private function getVersionRevision($idSite, $idContainer, $idContainerVersion): int
    {
        $key = $idSite . '/' . $idContainer . '/' . $idContainerVersion;
        if (!isset($this->versionRevisions[$key])) {
            $version = $this->getContainerVersionsDao()->getVersion($idSite, $idContainer, $idContainerVersion);
            if (empty($version)) {
                // not remembered, as the version may still be created later in the same request
                throw new ThingNotFoundException(Piwik::translate('TagManager_ErrorContainerVersionDoesNotExist'));
            }
            $this->versionRevisions[$key] = (int) $version['revision'];
        }

        return $this->versionRevisions[$key];
    }

    private function getContainerReleaseDao(): ContainerReleaseDao
    {
        if (!$this->containerReleaseDao) {
            $this->containerReleaseDao = StaticContainer::get(ContainerReleaseDao::class);
        }

        return $this->containerReleaseDao;
    }

    private function getContainerVersionsDao(): ContainerVersionsDao
    {
        if (!$this->containerVersionsDao) {
            $this->containerVersionsDao = StaticContainer::get(ContainerVersionsDao::class);
        }

        return $this->containerVersionsDao;
    }
}
