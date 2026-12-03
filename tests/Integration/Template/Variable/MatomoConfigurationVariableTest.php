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
    public function setUp(): void
    {
        parent::setUp();

        // the consent-exemption option is only offered while the feature flag is on
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'enabled'];
    }

    /**
     * Measuring under a compliance exemption says nothing about cookies. An exemption that
     * measures a visitor without consent ordinarily covers the cookies measurement uses, and a
     * site whose exemption does not asks for cookie consent as well, so the options are offered
     * together rather than each hiding the other.
     */
    public function testGetParametersOffersTheCookieOptionsAlongsideTheExemptionOption()
    {
        $conditions = $this->getParameterConditions();

        $this->assertSame('!requireConsent', $conditions['requireConsentForRestrictedData']);

        $this->assertStringNotContainsString(
            'requireConsentForRestrictedData',
            $conditions['requireCookieConsent'],
            'asking for cookie consent is hidden once the exemption option is selected'
        );
        $this->assertStringNotContainsString(
            'requireConsentForRestrictedData',
            $conditions['disableCookies'],
            'tracking without cookies is hidden once the exemption option is selected'
        );
    }

    /**
     * requireConsent() withholds every request until consent is given, which contradicts
     * measuring every visitor from the first page view, so those two do still hide each other.
     */
    public function testGetParametersKeepsRequireConsentAndTheExemptionOptionApart()
    {
        $conditions = $this->getParameterConditions();

        $this->assertStringContainsString(
            '!requireConsentForRestrictedData',
            $conditions['requireConsent'],
            'requireConsent is offered alongside the exemption option it contradicts'
        );
    }

    private function getParameterConditions(): array
    {
        $conditions = [];

        foreach (StaticContainer::get(MatomoConfigurationVariable::class)->getParameters() as $parameter) {
            $conditions[$parameter->getName()] = (string) $parameter->configureField()->condition;
        }

        return $conditions;
    }
}
