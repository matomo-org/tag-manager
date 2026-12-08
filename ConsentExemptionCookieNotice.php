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
use Piwik\Plugins\TagManager\Dao\TagsDao;
use Piwik\Plugins\TagManager\Dao\VariablesDao;
use Piwik\Plugins\TagManager\Model\Environment;
use Piwik\Plugins\TagManager\Template\Tag\MatomoTag;
use Piwik\Plugins\TagManager\Template\Variable\MatomoConfigurationVariable;

/**
 * Finds the published Matomo Configuration variables that were saved while the consent-exemption
 * option still turned cookies off, and that now set cookies for visitors who have not consented.
 *
 * The form used to hide *Require Cookie Consent* and *Disable Cookies* once the option was
 * selected, so these variables have neither. What counts is when the version was created, not
 * when it was published: a version created after the change was created while this warning was
 * shown on every page of its container, and publishing an older version again changes nothing in it.
 */
class ConsentExemptionCookieNotice
{
    public const OPTION_UPDATED_AT = 'TagManager_consentExemptionCookiesUpdatedAt';

    private const OPTION_PARAMETER = 'requireConsentForRestrictedData';

    private VariablesDao $variablesDao;

    private TagsDao $tagsDao;

    /**
     * The Matomo tags of each version already read, by site and version.
     *
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $matomoTagsByVersion = [];

    public function __construct(VariablesDao $variablesDao, TagsDao $tagsDao)
    {
        $this->variablesDao = $variablesDao;
        $this->tagsDao = $tagsDao;
    }

    public function recordUpdate(): void
    {
        // an update run again after being interrupted keeps the date it first recorded
        if (empty(Option::get(self::OPTION_UPDATED_AT))) {
            Option::set(self::OPTION_UPDATED_AT, Date::now()->getDatetime());
        }
        $this->forgetUpdateOnceNothingIsLeftToReview();
    }

    public function forgetUpdate(): void
    {
        Option::delete(self::OPTION_UPDATED_AT);
    }

    /**
     * Removes the recorded update once no version that could be published needs reviewing any more,
     * so that an instance with nothing to review, which is most of them, never looks for one again.
     * The feature flag is not checked: it may be turned on again while these versions exist.
     */
    public function forgetUpdateOnceNothingIsLeftToReview(): void
    {
        $updatedAt = Option::get(self::OPTION_UPDATED_AT);
        if (empty($updatedAt)) {
            return;
        }

        $variables = $this->variablesDao->getVariablesOfVersionsCreatedBefore(MatomoConfigurationVariable::ID, self::OPTION_PARAMETER, $updatedAt);
        foreach ($variables as $variable) {
            if ($this->setsCookiesWithoutConsent($variable)) {
                return;
            }
        }

        $this->forgetUpdate();
    }

    /**
     * @return string[] Names of the affected variables in the container's published versions, in the
     *                  order they were created.
     */
    public function getVariablesToReview(int $idSite, string $idContainer): array
    {
        $updatedAt = Option::get(self::OPTION_UPDATED_AT);
        if (empty($updatedAt) || !MatomoConfigurationVariable::isHybridTrackingAvailable()) {
            // With the feature flag off, the container leaves the option out, so nothing changed.
            return [];
        }

        $variables = $this->variablesDao->getReleasedVariablesOfVersionsCreatedBefore(
            $idSite,
            $idContainer,
            MatomoConfigurationVariable::ID,
            self::OPTION_PARAMETER,
            $updatedAt,
            Environment::ENVIRONMENT_PREVIEW
        );

        $names = [];
        foreach ($variables as $variable) {
            if ($this->setsCookiesWithoutConsent($variable)) {
                $names[$variable['name']] = true;
            }
        }

        return array_map('strval', array_keys($names));
    }

    /**
     * @param array<string, mixed> $variable As the variables DAO returns it.
     */
    private function setsCookiesWithoutConsent(array $variable): bool
    {
        $parameters = $variable['parameters'];

        return !empty($parameters[self::OPTION_PARAMETER])
            && empty($parameters['requireConsent'])
            && empty($parameters['requireCookieConsent'])
            && empty($parameters['disableCookies'])
            && $this->isUsedByAMatomoTag($variable);
    }

    /**
     * @param array<string, mixed> $variable
     */
    private function isUsedByAMatomoTag(array $variable): bool
    {
        $reference = '{{' . $variable['name'] . '}}';
        foreach ($this->getMatomoTags((int) $variable['idsite'], (int) $variable['idcontainerversion']) as $tag) {
            $matomoConfig = $tag['parameters'][MatomoTag::PARAM_MATOMO_CONFIG] ?? '';
            if (is_string($matomoConfig) && strpos($matomoConfig, $reference) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getMatomoTags(int $idSite, int $idContainerVersion): array
    {
        $key = $idSite . '-' . $idContainerVersion;
        if (!isset($this->matomoTagsByVersion[$key])) {
            $this->matomoTagsByVersion[$key] = array_values(array_filter(
                $this->tagsDao->getContainerTags($idSite, $idContainerVersion),
                function (array $tag): bool {
                    return $tag['type'] === MatomoTag::ID;
                }
            ));
        }

        return $this->matomoTagsByVersion[$key];
    }
}
