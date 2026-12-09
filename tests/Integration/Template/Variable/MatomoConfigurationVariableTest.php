<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration\Template\Variable;

use Piwik\Config;
use Piwik\Container\StaticContainer;
use Piwik\Plugins\TagManager\Template\Variable\MatomoConfigurationVariable;
use Piwik\Plugins\TagManager\tests\Framework\TestCase\IntegrationTestCase;

/**
 * @group TagManager
 * @group MatomoConfigurationVariable
 * @group MatomoConfigurationVariableTest
 * @group Plugins
 */
class MatomoConfigurationVariableTest extends IntegrationTestCase
{
    /**
     * The cookie options are offered alongside the consent-exemption option, while
     * requireConsent and the exemption option still hide each other.
     */
    public function test_getParameters_offersTheCookieOptionsAlongsideTheExemptionOption()
    {
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'enabled'];

        $this->assertSame([
            'disableCookies' => '!requireConsent && !requireCookieConsent',
            'requireConsent' => '!requireCookieConsent && !disableCookies && !requireConsentForRestrictedData',
            'requireCookieConsent' => '!requireConsent && !disableCookies',
            'requireConsentForRestrictedData' => '!requireConsent',
        ], $this->getConsentAndCookieConditions());
    }

    public function test_getParameters_namesTheCookieOptionsInTheExemptionOptionHelp()
    {
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'enabled'];

        $field = null;
        foreach (StaticContainer::get(MatomoConfigurationVariable::class)->getParameters() as $parameter) {
            if ($parameter->getName() === 'requireConsentForRestrictedData') {
                $field = $parameter->configureField();
            }
        }

        $this->assertStringContainsString('also select "Require cookie consent" if', (string) $field->description);
        $this->assertStringContainsString('with "Require cookie consent", call rememberCookieConsentGiven before', (string) $field->inlineHelp);
        $this->assertStringContainsString('or with "Disable cookies", call setConsentGiven', (string) $field->inlineHelp);
        $this->assertStringNotContainsString('%', $field->description . $field->inlineHelp);
    }

    public function test_getParameters_leavesTheExemptionOptionOutWhileTheFeatureFlagIsOff()
    {
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'disabled'];

        $this->assertSame([
            'disableCookies' => '!requireConsent && !requireCookieConsent',
            'requireConsent' => '!requireCookieConsent && !disableCookies',
            'requireCookieConsent' => '!requireConsent && !disableCookies',
        ], $this->getConsentAndCookieConditions());
    }

    private function getConsentAndCookieConditions(): array
    {
        $names = ['disableCookies', 'requireConsent', 'requireCookieConsent', 'requireConsentForRestrictedData'];
        $conditions = [];

        foreach (StaticContainer::get(MatomoConfigurationVariable::class)->getParameters() as $parameter) {
            if (in_array($parameter->getName(), $names, true)) {
                $conditions[$parameter->getName()] = (string) $parameter->configureField()->condition;
            }
        }

        return $conditions;
    }
}
