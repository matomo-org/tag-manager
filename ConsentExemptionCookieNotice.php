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
 * Finds the Matomo Configuration variables that were saved while the consent-exemption option still
 * turned cookies off, and that now set cookies for visitors who have not consented.
 *
 * The form used to hide *Require Cookie Consent* and *Disable Cookies* once the option was
 * selected, so these variables have neither. A variable counts until it has been saved again since:
 * in a version, until the version is replaced by one created after the change, since publishing an
 * older version again changes nothing in it; in the draft, until the variable is saved again, which
 * shows the cookie options next to it.
 *
 * Transition code for the 6.1 change: it can be removed in Matomo 7.
 */
class ConsentExemptionCookieNotice
{
    public const OPTION_UPDATED_AT = 'TagManager_consentExemptionCookiesUpdatedAt';

    private const EXEMPTION_PARAMETER = 'requireConsentForRestrictedData';

    private const CLEANUP_BATCH_SIZE = 100;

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
     * Removes the recorded update once no saved container needs reviewing any more, so that an
     * instance with nothing to review never looks for one again. The feature flag is not checked:
     * it may be turned on again while these variables exist.
     */
    public function forgetUpdateOnceNothingIsLeftToReview(): void
    {
        $updatedAt = Option::get(self::OPTION_UPDATED_AT);
        if (empty($updatedAt)) {
            return;
        }

        $afterIdVariable = 0;
        do {
            $variables = $this->variablesDao->getVariablesSavedBefore(
                MatomoConfigurationVariable::ID,
                self::EXEMPTION_PARAMETER,
                $updatedAt,
                $afterIdVariable,
                self::CLEANUP_BATCH_SIZE
            );
            foreach ($variables as $variable) {
                if ($this->setsCookiesWithoutConsent($variable)) {
                    return;
                }
                $afterIdVariable = $variable['idvariable'];
            }
        } while (count($variables) === self::CLEANUP_BATCH_SIZE);

        $this->forgetUpdate();
    }

    /**
     * @return string[] Names of the affected variables in the container's published versions and
     *                  draft, in the order they were created.
     */
    public function getVariablesToReview(int $idSite, string $idContainer): array
    {
        $updatedAt = Option::get(self::OPTION_UPDATED_AT);
        if (empty($updatedAt) || !MatomoConfigurationVariable::isHybridTrackingAvailable()) {
            // With the feature flag off, the container leaves the option out, so nothing changed.
            return [];
        }

        $variables = $this->variablesDao->getContainerVariablesSavedBefore(
            $idSite,
            $idContainer,
            MatomoConfigurationVariable::ID,
            self::EXEMPTION_PARAMETER,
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

        return !empty($parameters[self::EXEMPTION_PARAMETER])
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
        // as the container resolves {{...}}: the name is trimmed, and looked up case-insensitively
        $name = mb_strtolower(trim((string) $variable['name']));
        foreach ($this->getMatomoTags((int) $variable['idsite'], (int) $variable['idcontainerversion']) as $tag) {
            $matomoConfig = $tag['parameters'][MatomoTag::PARAM_MATOMO_CONFIG] ?? '';
            if (!is_string($matomoConfig) || !preg_match_all('/{{(.+?)}}/', $matomoConfig, $matches)) {
                continue;
            }
            foreach ($matches[1] as $reference) {
                if (mb_strtolower(trim($reference)) === $name) {
                    return true;
                }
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
                    // a paused tag is left out of the container, as in BaseContext
                    return $tag['type'] === MatomoTag::ID && $tag['status'] === TagsDao::STATUS_ACTIVE;
                }
            ));
        }

        return $this->matomoTagsByVersion[$key];
    }
}
