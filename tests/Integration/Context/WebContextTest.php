<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration\Context;

use Piwik\Config;
use Piwik\Container\StaticContainer;
use Piwik\Piwik;
use Piwik\Plugins\TagManager\API;
use Piwik\Plugins\TagManager\Configuration;
use Piwik\Plugins\TagManager\Context\WebContext;
use Piwik\Plugins\TagManager\Dao\TagsDao;
use Piwik\Plugins\TagManager\Dao\TriggersDao;
use Piwik\Plugins\TagManager\Dao\VariablesDao;
use Piwik\Plugins\TagManager\Exception\EntityRecursionException;
use Piwik\Plugins\TagManager\Model\Container;
use Piwik\Plugins\TagManager\TagManager;
use Piwik\Plugins\TagManager\Template\Trigger\PageViewTrigger;
use Piwik\Plugins\TagManager\Template\Variable\MatomoConfigurationVariable;
use Piwik\Plugins\TagManager\tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Tests\Framework\Fixture;

/**
 * @group TagManager
 * @group WebContext
 * @group API
 * @group WebContextTest
 * @group APITest
 * @group Plugins
 */
class WebContextTest extends IntegrationTestCase
{
    /**
     * @var int
     */
    private $idSite;

    /**
     * @var API
     */
    private $api;

    public function setUp(): void
    {
        parent::setUp();

        TagManager::$enableAutoContainerCreation = false;
        $this->idSite = Fixture::createWebsite('2014-01-01 02:03:04');
        $this->api = API::getInstance();
    }

    public function tearDown(): void
    {
        TagManager::$enableAutoContainerCreation = true;
        parent::tearDown();
    }

    private function getContainerDraftVersion($idContainer)
    {
        $containers = StaticContainer::get(Container::class);
        $containerVersion = $containers->getContainer($this->idSite, $idContainer);
        $idContainerVersion = null;
        if (!empty($containerVersion['draft']['idcontainerversion'])) {
            $idContainerVersion =  $containerVersion['draft']['idcontainerversion'];
        }
        return $idContainerVersion;
    }

    private function setupContainerWithRecursion($enablePreviewMode)
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');

        if ($enablePreviewMode) {
            $this->api->enablePreviewMode($this->idSite, $idContainer);
        }

        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $this->api->addContainerVariable(
            $this->idSite,
            $idContainer,
            $idContainerVersion,
            MatomoConfigurationVariable::ID,
            'MyVar',
            ['matomoUrl' => 'https://matomo.org{{MyVar}}', 'idSite' => $this->idSite]
        );

        return $idContainer;
    }

    public function test_defaultContainer_flow()
    {
        $containers = $this->api->getContainers(1);
        $this->assertEmpty($this->api->getContainers(1));
        Piwik::postEvent('PluginManager.pluginActivated', ['TagManager']);
        $containers = $this->api->getContainers(1);
        $this->assertNotEmpty($this->api->getContainers(1));
    }

    public function test_detectsRecursion_whenPreviewModeEnabled()
    {
        $this->expectException(EntityRecursionException::class);
        $this->expectExceptionMessage('It seems an entity references itself or a recursion is caused in some other way. It may be related due to these entites: "MyVar"');

        $this->setupContainerWithRecursion($enablePreviewMode = true);
    }

    public function test_detectsRecursion_whenPreviewModeNotEnabled()
    {
        $this->expectException(EntityRecursionException::class);
        $this->expectExceptionMessage('It seems an entity references itself or a recursion is caused in some other way. It may be related due to these entites: "MyVar"');

        $this->setupContainerWithRecursion($enablePreviewMode = false);
    }

    public function test_detectsRecursion_addVarialbeWillDeleteTheVariable()
    {
        try {
            $this->setupContainerWithRecursion($enablePreviewMode = false);
        } catch (EntityRecursionException $e) {
            $dao = new VariablesDao();
            $var = $dao->getAllVariables();
            $this->assertEquals('deleted', $var[0]['status']);
            $this->assertEquals('MyVar', $var[0]['name']);
            $this->assertCount(1, $var);
            return;
        }

        $this->fail('An expected exception has not been thrown');
    }

    public function test_detectsRecursion_updateVariableWillRestoreOriginalValueWhenRecursionDetected()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $idVariable = $this->api->addContainerVariable(
            $this->idSite,
            $idContainer,
            $idContainerVersion,
            MatomoConfigurationVariable::ID,
            'MyVar',
            ['matomoUrl' => 'https://matomo.org', 'idSite' => $this->idSite]
        );

        try {
            $this->api->updateContainerVariable(
                $this->idSite,
                $idContainer,
                $idContainerVersion,
                $idVariable,
                'MyVar2',
                ['matomoUrl' => 'https://matomo.org{{MyVar2}}', 'idSite' => $this->idSite]
            );
        } catch (EntityRecursionException $e) {
            $dao = new VariablesDao();
            $var = $dao->getAllVariables();
            $this->assertEquals('active', $var[0]['status']);
            $this->assertEquals('MyVar', $var[0]['name']);
            $this->assertEquals('https://matomo.org', $var[0]['parameters']['matomoUrl']);
            $this->assertCount(1, $var);
            return;
        }

        $this->fail('An expected exception has not been thrown');
    }

    public function test_generate_ignoresEntitiesWithUnavailableTypes()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $now = '2018-01-01 02:03:04';

        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
        $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, 'CustomImage', 'MyImageTag', ['customImageSrc' => 'https://matomo.org/foo.png'], [$idTrigger]);

        // types that are not available, eg because the plugin providing them is no longer active
        $tagsDao = StaticContainer::get(TagsDao::class);
        $tagsDao->createTag($this->idSite, $idContainerVersion, 'NotAvailableTag', 'UnavailableTag', [], [$idTrigger], [], 'unlimited', 0, 999, null, null, $now);
        $triggersDao = StaticContainer::get(TriggersDao::class);
        $idUnavailableTrigger = $triggersDao->createTrigger($this->idSite, $idContainerVersion, 'NotAvailableTrigger', 'UnavailableTrigger', [], [], $now);
        // a tag blocked by an unavailable trigger must not fire without that block
        $tagsDao->createTag($this->idSite, $idContainerVersion, 'CustomImage', 'TagWithUnavailableBlockTrigger', ['customImageSrc' => 'https://matomo.org/bar.png'], [$idTrigger], [$idUnavailableTrigger], 'unlimited', 0, 999, null, null, $now);
        $variablesDao = StaticContainer::get(VariablesDao::class);
        $variablesDao->createVariable($this->idSite, $idContainerVersion, 'NotAvailableVariable', 'UnavailableVariable', [], null, [], $now);
        $triggersDao->createTrigger($this->idSite, $idContainerVersion, PageViewTrigger::ID, 'TriggerWithUnavailableVariable', [], [
            ['actual' => 'UnavailableVariable', 'comparison' => 'equals', 'expected' => 'foo'],
        ], $now);

        // entities referencing the unavailable variable must not run with an unresolved value
        $tagsDao->createTag($this->idSite, $idContainerVersion, 'CustomImage', 'TagWithUnavailableVariableParam', ['customImageSrc' => '{{UnavailableVariable}}'], [$idTrigger], [], 'unlimited', 0, 999, null, null, $now);
        $variablesDao->createVariable($this->idSite, $idContainerVersion, MatomoConfigurationVariable::ID, 'NestedVariable', ['matomoUrl' => '{{UnavailableVariable}}', 'idSite' => $this->idSite], null, [], $now);
        $tagsDao->createTag($this->idSite, $idContainerVersion, 'CustomImage', 'TagWithNestedVariable', ['customImageSrc' => '{{NestedVariable}}'], [$idTrigger], [], 'unlimited', 0, 999, null, null, $now);
        $triggersDao->createTrigger($this->idSite, $idContainerVersion, 'CustomEvent', 'TriggerWithUnavailableVariableParam', ['eventName' => '{{UnavailableVariable}}'], [], $now);

        // the preview release keeps the entity names in the generated container
        $this->api->enablePreviewMode($this->idSite, $idContainer, $idContainerVersion);

        $containers = StaticContainer::get(Container::class);
        $container = $containers->getContainer($this->idSite, $idContainer);
        $files = StaticContainer::get(WebContext::class)->generate($container);
        $js = implode("\n", $files);

        $this->assertStringContainsString('MyImageTag', $js);
        $this->assertStringContainsString('MyPageViewTrigger', $js);
        $this->assertStringNotContainsString('NotAvailableTag', $js);
        $this->assertStringNotContainsString('NotAvailableTrigger', $js);
        $this->assertStringNotContainsString('NotAvailableVariable', $js);
        $this->assertStringNotContainsString('UnavailableTag', $js);
        $this->assertStringNotContainsString('UnavailableTrigger', $js);
        $this->assertStringNotContainsString('UnavailableVariable', $js);
        $this->assertStringNotContainsString('TriggerWithUnavailableVariable', $js);
        $this->assertStringNotContainsString('TagWithUnavailableBlockTrigger', $js);
        $this->assertStringNotContainsString('TagWithUnavailableVariableParam', $js);
        $this->assertStringNotContainsString('NestedVariable', $js);
        $this->assertStringNotContainsString('TagWithNestedVariable', $js);
        $this->assertStringNotContainsString('TriggerWithUnavailableVariableParam', $js);
    }

    public function test_generate_ignoresEntitiesUsingADisabledPreConfiguredVariable()
    {
        Config::getInstance()->TagManager = [Configuration::KEY_DISABLED_VARIABLES => ['PageUrl']];

        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $now = '2018-01-01 02:03:04';

        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
        $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, 'CustomImage', 'MyImageTag', ['customImageSrc' => 'https://matomo.org/foo.png'], [$idTrigger]);
        $tagsDao = StaticContainer::get(TagsDao::class);
        $tagsDao->createTag($this->idSite, $idContainerVersion, 'CustomImage', 'TagWithDisabledVariable', ['customImageSrc' => 'https://matomo.org/foo.png?u={{PageUrl}}'], [$idTrigger], [], 'unlimited', 0, 999, null, null, $now);
        $triggersDao = StaticContainer::get(TriggersDao::class);
        $triggersDao->createTrigger($this->idSite, $idContainerVersion, PageViewTrigger::ID, 'TriggerWithDisabledVariable', [], [
            ['actual' => 'PageUrl', 'comparison' => 'equals', 'expected' => 'foo'],
        ], $now);

        $this->api->enablePreviewMode($this->idSite, $idContainer, $idContainerVersion);

        $containers = StaticContainer::get(Container::class);
        $container = $containers->getContainer($this->idSite, $idContainer);
        $js = implode("\n", StaticContainer::get(WebContext::class)->generate($container));

        $this->assertStringContainsString('MyImageTag', $js);
        $this->assertStringNotContainsString('TagWithDisabledVariable', $js);
        $this->assertStringNotContainsString('TriggerWithDisabledVariable', $js);
    }

    /**
     * The consent-exemption option is only offered while the hybrid tracking feature flag is on. A
     * container released with it on stops applying it once the flag is turned off, the next time
     * the release is generated, without a new version having to be published.
     */
    public function test_generate_leavesOutAParameterTheVariableTypeNoLongerDefines()
    {
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'enabled'];

        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);

        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, MatomoConfigurationVariable::ID, 'MyConfig', [
            'matomoUrl' => 'https://matomo.org',
            'idSite' => $this->idSite,
            'requireConsentForRestrictedData' => true,
        ]);
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
        $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, 'Matomo', 'MyMatomoTag', ['matomoConfig' => '{{MyConfig}}', 'trackingType' => 'pageview'], [$idTrigger]);

        $this->api->enablePreviewMode($this->idSite, $idContainer, $idContainerVersion);
        $container = StaticContainer::get(Container::class)->getContainer($this->idSite, $idContainer);

        $js = implode("\n", StaticContainer::get(WebContext::class)->generate($container));
        $this->assertStringContainsString('"requireConsentForRestrictedData":true', $js, 'the option applies while the flag is on');

        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'disabled'];

        $js = implode("\n", StaticContainer::get(WebContext::class)->generate($container));
        $this->assertStringContainsString('MyMatomoTag', $js);
        $this->assertStringNotContainsString('"requireConsentForRestrictedData":', $js, 'the option still applies with the flag off');
    }

    /**
     * A tracker told that consent gates restricted data reads the measurement consent cookie to
     * answer whether consent is still awaited, so the cookie posture has to be settled before it
     * is asked. Applied the other way round it answers about a cookie it is about to stop being
     * able to read.
     */
    public function test_generate_appliesTheCookieOptionsBeforeTheConsentExemption()
    {
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'enabled'];

        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);

        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, MatomoConfigurationVariable::ID, 'MyConfig', [
            'matomoUrl' => 'https://matomo.org',
            'idSite' => $this->idSite,
            'requireConsentForRestrictedData' => true,
            'disableCookies' => true,
        ]);
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
        $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, 'Matomo', 'MyMatomoTag', ['matomoConfig' => '{{MyConfig}}', 'trackingType' => 'pageview'], [$idTrigger]);

        $this->api->enablePreviewMode($this->idSite, $idContainer, $idContainerVersion);
        $container = StaticContainer::get(Container::class)->getContainer($this->idSite, $idContainer);

        $js = implode("\n", StaticContainer::get(WebContext::class)->generate($container));

        $disableCookies = strpos($js, 'tracker.disableCookies();');
        $consentExemption = strpos($js, 'tracker.requireConsentForRestrictedData();');

        $this->assertNotFalse($disableCookies, 'the generated container never calls disableCookies()');
        $this->assertNotFalse($consentExemption, 'the generated container never calls requireConsentForRestrictedData()');
        $this->assertLessThan($consentExemption, $disableCookies, 'disableCookies() is applied after the consent exemption, which then reads a cookie the tracker is about to stop being able to read');
    }

    public function test_generate_doesNotRenderVariablesDescribedByStoredArrayParameters()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $now = '2018-01-01 02:03:04';

        $nestedVariable = [
            'type' => 'CustomJsFunction',
            'name' => 'NestedFunction',
            'parameters' => ['jsFunction' => 'function () { return "nestedFunctionBody"; }'],
        ];

        // stored directly to cover data that was saved before input validation was in place
        $variablesDao = StaticContainer::get(VariablesDao::class);
        $variablesDao->createVariable($this->idSite, $idContainerVersion, MatomoConfigurationVariable::ID, 'MyConfig', [
            'matomoUrl' => 'https://matomo.org',
            'idSite' => $this->idSite,
            'customData' => [
                ['name' => 'pageUrl', 'value' => '{{PageUrl}}'],
                ['name' => 'nested', 'value' => $nestedVariable],
                ['name' => 'joined', 'value' => ['joinedVariable' => [$nestedVariable]]],
            ],
            'customDimensions' => $nestedVariable,
        ], null, [], $now);

        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
        $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, 'Matomo', 'MyMatomoTag', ['matomoConfig' => '{{MyConfig}}', 'trackingType' => 'pageview'], [$idTrigger]);

        $this->api->enablePreviewMode($this->idSite, $idContainer, $idContainerVersion);

        $containers = StaticContainer::get(Container::class);
        $container = $containers->getContainer($this->idSite, $idContainer);
        $js = implode("\n", StaticContainer::get(WebContext::class)->generate($container));

        $this->assertStringContainsString('MyMatomoTag', $js);
        $this->assertStringContainsString("Templates['PageUrlVariable']", $js);
        $this->assertStringNotContainsString('"type":"CustomJsFunction"', $js);
        $this->assertStringNotContainsString("Templates['CustomJsFunctionVariable", $js);
        $this->assertStringContainsString('{"name":"joined","value":[]}', $js);
    }

    public function test_addContainerVariable_dropsUnsupportedMultiTupleEntries()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);

        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, MatomoConfigurationVariable::ID, 'MyConfig', [
            'matomoUrl' => 'https://matomo.org',
            'idSite' => $this->idSite,
            'customData' => [
                'type' => 'CustomJsFunction',
                'parameters' => ['jsFunction' => 'function () {}'],
                ['name' => 'foo', 'value' => 'bar', 'type' => 'CustomJsFunction'],
            ],
        ]);

        $variables = $this->api->getContainerVariables($this->idSite, $idContainer, $idContainerVersion);
        $this->assertSame([['name' => 'foo', 'value' => 'bar']], $variables[0]['parameters']['customData']);
    }

    public function test_createContainerVersion_dropsUnsupportedMultiTupleEntriesAlreadyStoredInTheDraft()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);

        // stored directly to cover data that was saved before multi tuple values were normalized
        StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idContainerVersion, MatomoConfigurationVariable::ID, 'MyConfig', [
            'matomoUrl' => 'https://matomo.org',
            'idSite' => $this->idSite,
            'customData' => [
                ['name' => 'foo', 'value' => 'bar'],
                ['name' => 'nested', 'value' => ['type' => 'CustomJsFunction']],
            ],
        ], null, [], '2018-01-01 02:03:04');

        $idNewVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');

        $variables = $this->api->getContainerVariables($this->idSite, $idContainer, $idNewVersion);
        $this->assertSame([['name' => 'foo', 'value' => 'bar'], ['name' => 'nested']], $variables[0]['parameters']['customData']);
    }
}
