<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager;

use Piwik\Date;
use Piwik\Option;
use Piwik\Plugins\TagManager\Dao\ContainerReleaseDao;
use Piwik\Plugins\TagManager\Dao\VariablesDao;
use Piwik\Plugins\TagManager\Model\Environment;
use Piwik\Plugins\TagManager\Template\Variable\MatomoConfigurationVariable;

/**
 * Finds the published Matomo Configuration variables that were saved while the consent-exemption
 * option still turned cookies off, and that now set cookies for visitors who have not consented.
 *
 * The form used to hide *Require Cookie Consent* and *Disable Cookies* once the option was
 * selected, so these variables have neither. A version published after the update was saved with
 * both options in view, so it is left alone whatever it selects.
 */
class ConsentExemptionCookieNotice
{
    public const OPTION_UPDATED_AT = 'TagManager_consentExemptionCookiesUpdatedAt';

    /**
     * @var VariablesDao
     */
    private $variablesDao;

    /**
     * @var ContainerReleaseDao
     */
    private $releasesDao;

    public function __construct(VariablesDao $variablesDao, ContainerReleaseDao $releasesDao)
    {
        $this->variablesDao = $variablesDao;
        $this->releasesDao = $releasesDao;
    }

    public function recordUpdate(): void
    {
        Option::set(self::OPTION_UPDATED_AT, Date::now()->getDatetime());
        $this->forgetUpdateOnceNothingIsLeftToReview();
    }

    /**
     * Removes the recorded update once no published version needs reviewing any more, so that an
     * instance with nothing to review, which is most of them, never looks for one again.
     */
    public function forgetUpdateOnceNothingIsLeftToReview(): void
    {
        $updatedAt = Option::get(self::OPTION_UPDATED_AT);
        if (empty($updatedAt)) {
            return;
        }

        $releasesBySite = [];
        foreach ($this->releasesDao->getAllReleases() as $release) {
            if ($release['status'] === ContainerReleaseDao::STATUS_ACTIVE) {
                $releasesBySite[(int) $release['idsite']][] = $release;
            }
        }

        foreach ($releasesBySite as $idSite => $releases) {
            // the feature flag is not checked: it may be turned on again while these versions are live
            if (!empty($this->findVariablesToReview($idSite, $releases, $updatedAt))) {
                return;
            }
        }

        Option::delete(self::OPTION_UPDATED_AT);
    }

    /**
     * @param array<int, array{environment: string, release_date: string, idcontainerversion: int|string}> $releases
     *        The container's releases, as `Model\Container::getContainer()` returns them.
     * @return string[] Names of the affected variables, in the order they were created.
     */
    public function getVariablesToReview(int $idSite, array $releases): array
    {
        $updatedAt = Option::get(self::OPTION_UPDATED_AT);
        if (empty($updatedAt) || !MatomoConfigurationVariable::isHybridTrackingAvailable()) {
            // With the feature flag off, the container leaves the option out, so nothing changed.
            return [];
        }

        return $this->findVariablesToReview($idSite, $releases, $updatedAt);
    }

    /**
     * @param array<int, array{environment: string, release_date: string, idcontainerversion: int|string}> $releases
     * @return string[]
     */
    private function findVariablesToReview(int $idSite, array $releases, string $updatedAt): array
    {
        $idContainerVersions = [];
        foreach ($releases as $release) {
            if ($release['environment'] !== Environment::ENVIRONMENT_PREVIEW && $release['release_date'] < $updatedAt) {
                $idContainerVersions[(int) $release['idcontainerversion']] = true;
            }
        }

        $names = [];
        foreach (array_keys($idContainerVersions) as $idContainerVersion) {
            foreach ($this->variablesDao->getContainerVariables($idSite, $idContainerVersion) as $variable) {
                if ($variable['type'] === MatomoConfigurationVariable::ID && $this->setsCookiesWithoutConsent($variable['parameters'])) {
                    $names[$variable['name']] = true;
                }
            }
        }

        return array_map('strval', array_keys($names));
    }

    private function setsCookiesWithoutConsent(array $parameters): bool
    {
        return !empty($parameters['requireConsentForRestrictedData'])
            && empty($parameters['requireConsent'])
            && empty($parameters['requireCookieConsent'])
            && empty($parameters['disableCookies']);
    }
}
