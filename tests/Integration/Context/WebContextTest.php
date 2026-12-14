<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration\Context;

use Piwik\Common;
use Piwik\Config;
use Piwik\Container\StaticContainer;
use Piwik\Db;
use Piwik\Log\LoggerInterface;
use Piwik\Nonce;
use Piwik\Piwik;
use Piwik\Plugins\TagManager\API;
use Piwik\Plugins\TagManager\Configuration;
use Piwik\Plugins\TagManager\Context\AndroidContext;
use Piwik\Plugins\TagManager\Context\BaseContext;
use Piwik\Plugins\TagManager\Context\iOSContext;
use Piwik\Plugins\TagManager\Context\Storage\Filesystem;
use Piwik\Plugins\TagManager\Context\Storage\Memory;
use Piwik\Plugins\TagManager\Context\Storage\StorageInterface;
use Piwik\Plugins\TagManager\Context\WebContext;
use Piwik\Plugins\TagManager\Controller;
use Piwik\Plugins\TagManager\Dao\ContainerReleaseDao;
use Piwik\Plugins\TagManager\Dao\TagsDao;
use Piwik\Plugins\TagManager\Dao\TriggersDao;
use Piwik\Plugins\TagManager\Dao\VariablesDao;
use Piwik\Plugins\TagManager\Exception\ContainerTooLargeException;
use Piwik\Plugins\TagManager\Exception\EntityRecursionException;
use Piwik\Plugins\TagManager\Model\Container;
use Piwik\Plugins\TagManager\Model\Environment;
use Piwik\Plugins\TagManager\TagManager;
use Piwik\Plugins\TagManager\Template\Tag\CustomHtmlTag;
use Piwik\Plugins\TagManager\Template\Trigger\PageViewTrigger;
use Piwik\Plugins\TagManager\Template\Variable\CustomJsFunctionVariable;
use Piwik\Plugins\TagManager\Template\Variable\CustomRequestProcessingVariable;
use Piwik\Plugins\TagManager\Template\Variable\DataLayerVariable;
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
    // each nested variable is this many times larger than the one before it
    private const NESTED_REFERENCES = 20;

    /**
     * @var int
     */
    private $idSite;

    /**
     * @var API
     */
    private $api;

    /**
     * @var string
     */
    private $largeVariableContainer;

    /**
     * How often a variable was looked up by name
     * @var int
     */
    public static $variableLookups = 0;

    public function setUp(): void
    {
        parent::setUp();

        TagManager::$enableAutoContainerCreation = false;
        $this->idSite = Fixture::createWebsite('2014-01-01 02:03:04');
        $this->api = API::getInstance();
        self::$variableLookups = 0;
    }

    public function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        TagManager::$enableAutoContainerCreation = true;
        parent::tearDown();
    }

    public function provideContainerConfig()
    {
        return [
            VariablesDao::class => \Piwik\DI::factory(function () {
                return new class extends VariablesDao {
                    public function findVariableByName($idSite, $idContainerVersion, $variableName)
                    {
                        WebContextTest::$variableLookups++;
                        return parent::findVariableByName($idSite, $idContainerVersion, $variableName);
                    }
                };
            }),
        ];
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

    public function test_detectsRecursion_addVarialbeWillNotStoreTheVariable()
    {
        try {
            $this->setupContainerWithRecursion($enablePreviewMode = false);
        } catch (EntityRecursionException $e) {
            $this->assertSame([], (new VariablesDao())->getAllVariables());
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

    public function test_generate_appliesTheConsentExemptionOption()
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
        $this->assertStringContainsString('"requireConsentForRestrictedData":true', $js);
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

    public function test_generate_ignoresATriggerWithANonScalarConditionActual()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);

        $triggersDao = StaticContainer::get(TriggersDao::class);
        $triggersDao->createTrigger($this->idSite, $idContainerVersion, PageViewTrigger::ID, 'IgnoredTrigger', [], [
            ['actual' => ['PageUrl'], 'comparison' => 'equals', 'expected' => '1'],
        ], '2018-01-01 02:03:04');
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger', [], [
            ['actual' => 'PageUrl', 'comparison' => 'contains', 'expected' => 'foo'],
        ]);
        $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, 'CustomImage', 'MyImageTag', ['customImageSrc' => 'https://matomo.org/foo.png'], [$idTrigger]);

        $this->api->enablePreviewMode($this->idSite, $idContainer, $idContainerVersion);

        $container = StaticContainer::get(Container::class)->getContainer($this->idSite, $idContainer);
        $js = implode("\n", StaticContainer::get(WebContext::class)->generate($container));

        $this->assertStringContainsString('MyPageViewTrigger', $js);
        $this->assertStringNotContainsString('IgnoredTrigger', $js);
    }

    public function test_generate_keepsATriggerWithANumericConditionActual()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);

        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, DataLayerVariable::ID, '123', ['dataLayerName' => 'myNumericVariable']);
        $idTrigger = StaticContainer::get(TriggersDao::class)->createTrigger($this->idSite, $idContainerVersion, PageViewTrigger::ID, 'NumericNameTrigger', [], [
            ['actual' => 123, 'comparison' => 'equals', 'expected' => '1'],
        ], '2018-01-01 02:03:04');
        $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, 'CustomImage', 'MyImageTag', ['customImageSrc' => 'https://matomo.org/foo.png'], [$idTrigger]);

        $this->api->enablePreviewMode($this->idSite, $idContainer, $idContainerVersion);

        $container = StaticContainer::get(Container::class)->getContainer($this->idSite, $idContainer);
        $js = implode("\n", StaticContainer::get(WebContext::class)->generate($container));

        $this->assertStringContainsString('NumericNameTrigger', $js);
        $this->assertStringContainsString('myNumericVariable', $js);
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

    public function test_addContainerVariable_refusesAVariableThatMakesTheContainerTooLarge()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);

        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);

        $variables = array_column((new VariablesDao())->getAllVariables(), 'status', 'name');
        $this->assertArrayNotHasKey('Nested' . $refusedLevel, $variables);
        $this->assertSame('active', $variables['Nested' . ($refusedLevel - 1)]);
    }

    public function test_addContainerVariable_refusesAVariableOverAConfiguredLimit()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        // each level references the one below twenty times, so this admits level 1 but not level 2, which the default limit admits
        Config::getInstance()->TagManager = ['max_container_size' => '100000'];

        $this->assertSame(2, $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion));
    }

    public function test_addContainerTag_refusesATagThatMakesTheContainerTooLarge()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger');

        try {
            $this->api->addContainerTag(
                $this->idSite,
                $idContainer,
                $idContainerVersion,
                CustomHtmlTag::ID,
                // named like a variable, which must not let it be weighed as that variable
                'Nested0',
                ['customHtml' => str_repeat('{{Nested' . ($refusedLevel - 1) . '}}', self::NESTED_REFERENCES)],
                [$idTrigger]
            );
        } catch (ContainerTooLargeException $e) {
            $this->assertSame([], (new TagsDao())->getAllTags());
            return;
        }

        $this->fail('An expected exception has not been thrown');
    }

    public function test_resumeContainerTag_keepsTheTagPausedWhenResumingMakesTheContainerTooLarge()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
        $idTag = $this->api->addContainerTag(
            $this->idSite,
            $idContainer,
            $idContainerVersion,
            CustomHtmlTag::ID,
            'Large',
            ['customHtml' => str_repeat('{{Nested' . ($refusedLevel - 1) . '}}', self::NESTED_REFERENCES)],
            [$idTrigger],
            [],
            'unlimited',
            0,
            999,
            null,
            null,
            '',
            'paused'
        );

        try {
            $this->api->resumeContainerTag($this->idSite, $idContainer, $idContainerVersion, $idTag);
        } catch (ContainerTooLargeException $e) {
            $this->assertSame('paused', $this->api->getContainerTag($this->idSite, $idContainer, $idContainerVersion, $idTag)['status']);
            return;
        }

        $this->fail('An expected exception has not been thrown');
    }

    public function test_resumeContainerTag_leavesAnActiveTagActiveWhenTheContainerIsAlreadyTooLarge()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
        $idTag = $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, CustomHtmlTag::ID, 'Active', ['customHtml' => 'x'], [$idTrigger]);

        // stored without the API, which refuses it
        StaticContainer::get(VariablesDao::class)->createVariable(
            $this->idSite,
            $idContainerVersion,
            MatomoConfigurationVariable::ID,
            'TooLarge',
            $this->getNestedVariableParameters($refusedLevel),
            false,
            [],
            '2020-01-01 00:00:00'
        );

        try {
            $this->api->resumeContainerTag($this->idSite, $idContainer, $idContainerVersion, $idTag);
        } catch (ContainerTooLargeException $e) {
            // the container was already too large before the call
        }

        $this->assertSame('active', $this->api->getContainerTag($this->idSite, $idContainer, $idContainerVersion, $idTag)['status']);
    }

    public function test_addContainerTrigger_refusesATriggerThatMakesTheContainerTooLarge()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);

        try {
            $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'Large', [], $this->getLargeConditions($refusedLevel));
        } catch (ContainerTooLargeException $e) {
            $this->assertSame([], (new TriggersDao())->getAllTriggers());
            return;
        }

        $this->fail('An expected exception has not been thrown');
    }

    public function test_updateContainerTrigger_restoresTheTriggerWhenTheUpdateMakesTheContainerTooLarge()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'Small');

        try {
            $this->api->updateContainerTrigger($this->idSite, $idContainer, $idContainerVersion, $idTrigger, 'Large', [], $this->getLargeConditions($refusedLevel));
        } catch (ContainerTooLargeException $e) {
            $trigger = $this->api->getContainerTrigger($this->idSite, $idContainer, $idContainerVersion, $idTrigger);
            $this->assertSame('Small', $trigger['name']);
            $this->assertSame([], $trigger['conditions']);
            return;
        }

        $this->fail('An expected exception has not been thrown');
    }

    /**
     * @dataProvider getLargeVariableReferences
     */
    public function test_addContainerVariable_countsTheDefinitionOfAVariableExpandedIntoACustomJsFunction(string $name, string $reference)
    {
        $idContainerVersion = $this->addContainerWithLargeVariable($name);

        // the variable is defined once more for the function, which makes the container too large
        $this->expectException(ContainerTooLargeException::class);
        $this->api->addContainerVariable($this->idSite, $this->largeVariableContainer, $idContainerVersion, CustomJsFunctionVariable::ID, 'Expanded', ['jsFunction' => 'function () { return ' . $reference . '; }']);
    }

    /**
     * @dataProvider getLargeVariableReferences
     */
    public function test_addContainerVariable_countsAVariableExpandedIntoACustomJsFunctionOnlyOnce(string $name, string $reference)
    {
        Config::getInstance()->TagManager = ['max_container_size' => '150000'];
        $idContainerVersion = $this->addContainerWithLargeVariable($name);

        // each further use is a call by the variable's index, where a copy of the variable each would be far too large
        $idVariable = $this->api->addContainerVariable($this->idSite, $this->largeVariableContainer, $idContainerVersion, CustomJsFunctionVariable::ID, 'Expanded', ['jsFunction' => 'function () { return ' . str_repeat($reference . ' + ', 200) . '""; }']);

        $this->assertNotEmpty($idVariable);
    }

    public function getLargeVariableReferences(): array
    {
        return [
            'name' => ['Large', '{{Large}}'],
            'name with a brace' => ['Large}', '"{{Large}}}"'],
        ];
    }

    /**
     * @dataProvider getMobileContexts
     */
    public function test_addContainerVariable_ignoresMacrosThatAMobileContextDoesNotExpand(string $contextClass)
    {
        $idContainer = $this->api->addContainer($this->idSite, StaticContainer::get($contextClass)->getId(), 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);

        $idVariable = $this->api->addContainerVariable(
            $this->idSite,
            $idContainer,
            $idContainerVersion,
            CustomJsFunctionVariable::ID,
            'Large',
            ['jsFunction' => 'function () { return ' . str_repeat('"{{{Nested' . ($refusedLevel - 1) . '}}}" + ', self::NESTED_REFERENCES) . '""; }']
        );

        $this->assertNotEmpty($idVariable);
    }

    public function getMobileContexts(): array
    {
        return [
            'android' => [AndroidContext::class],
            'ios' => [iOSContext::class],
        ];
    }

    public function test_addContainerVariable_refusesNestedVariablesReferencedInADifferentCase()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);

        // names are looked up case-insensitively, so each reference must still be resolved only once
        $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion, 'nested');

        // resolving every reference again would look each level up 40 times as often as the one above it
        $this->assertLessThan(1000, self::$variableLookups);
    }

    public function test_addContainerVariable_countsPreConfiguredVariablesExpandedIntoACustomJsFunction()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);

        // the context replaces a pre-configured {{macro}} with code many times its own length
        $response = StaticContainer::get(WebContext::class)->getPreConfiguredVariablesJSCodeResponse(WebContext::ID);
        $lengths = array_map('strlen', $response['values']);
        $longest = array_search(max($lengths), $lengths);
        $references = intdiv(BaseContext::MAX_CONTAINER_WEIGHT, $lengths[$longest]) + 1;
        $this->assertLessThan(BaseContext::MAX_CONTAINER_WEIGHT / 4, $references * strlen($response['keys'][$longest]));

        $this->expectException(ContainerTooLargeException::class);
        $this->api->addContainerVariable(
            $this->idSite,
            $idContainer,
            $idContainerVersion,
            CustomJsFunctionVariable::ID,
            'Large',
            ['jsFunction' => 'function () { return ' . str_repeat($response['keys'][$longest] . ' + ', $references) . '""; }']
        );
    }

    public function test_addContainerVariable_refusesNestedVariablesAlreadyReferencedByATag()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
        $references = '';
        for ($level = 0; $level < 10; $level++) {
            $references .= '{{Nested' . $level . '}}';
        }
        // the tag resolves each variable before the container's own list does, which must not resolve it again
        $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, CustomHtmlTag::ID, 'References', ['customHtml' => $references], [$idTrigger]);

        $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);
    }

    /**
     * @dataProvider getOuterVariableCopies
     */
    public function test_generate_doesNotExpandMacrosInsideAVariableAlreadyExpandedIntoACustomJsFunction(int $outerCopies)
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $this->api->enablePreviewMode($this->idSite, $idContainer);

        // Outer expands Middle, whose own jsFunction references Inner; Middle is created first so its key is replaced first
        $references = 150;
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, CustomJsFunctionVariable::ID, 'Middle', ['jsFunction' => 'function () { return ' . str_repeat('{{Inner}} + ', $references) . '""; }']);
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, 'Constant', 'Inner', ['constantValue' => str_repeat('x', 500)]);
        // copies with the same function share one template, which must still be expanded only once
        for ($copy = 1; $copy <= $outerCopies; $copy++) {
            $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, CustomJsFunctionVariable::ID, 'Outer' . $copy, ['jsFunction' => 'function () { return ' . str_repeat('{{Middle}} + ', $references) . '""; }']);
        }

        $container = $this->api->getContainer($this->idSite, $idContainer);
        $previewPath = StaticContainer::get(WebContext::class)->getJsTargetPath($this->idSite, $idContainer, Environment::ENVIRONMENT_PREVIEW, $container['created_date']);
        $files = StaticContainer::get(Container::class)->generateContainer($this->idSite, $idContainer);

        $this->assertLessThan(BaseContext::MAX_CONTAINER_WEIGHT, strlen($files[$previewPath]));
    }

    public function getOuterVariableCopies(): array
    {
        return [
            'one copy' => [1],
            'two copies sharing a template' => [2],
        ];
    }

    public function test_generate_resolvesAVariableReferencingAnUnavailableVariableOnlyOnce()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, 'Constant', 'Chain0', ['constantValue' => 'x']);
        // the variable stops being available, so every variable referencing it is left out and adds no weight
        $updated = Db::query('UPDATE ' . Common::prefixTable('tagmanager_variable') . ' SET type = ? WHERE name = ? AND idcontainerversion = ?', ['NotAvailableVariable', 'Chain0', $idContainerVersion]);
        $this->assertSame(1, $updated->rowCount());

        for ($level = 1; $level <= 12; $level++) {
            $userId = '{{Chain' . ($level - 1) . '}}{{Chain' . ($level - 1) . '}}';
            $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, MatomoConfigurationVariable::ID, 'Chain' . $level, ['matomoUrl' => 'https://matomo.org', 'idSite' => $this->idSite, 'userId' => $userId]);
        }

        // resolving each of the 2^12 paths through the chain would look the variables up thousands of times
        $this->assertLessThan(1000, self::$variableLookups);
    }

    public function test_importContainerVersion_restoresTheDraftWhenTheImportIsTooLarge()
    {
        $idSourceContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'source');
        $idSourceVersion = $this->getContainerDraftVersion($idSourceContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idSourceContainer, $idSourceVersion);
        // stored without the API, which refuses it
        StaticContainer::get(VariablesDao::class)->createVariable(
            $this->idSite,
            $idSourceVersion,
            MatomoConfigurationVariable::ID,
            'TooLarge',
            $this->getNestedVariableParameters($refusedLevel),
            false,
            [],
            '2020-01-01 00:00:00'
        );
        $export = json_encode($this->api->exportContainerVersion($this->idSite, $idSourceContainer));

        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $this->api->addContainerVariable($this->idSite, $idContainer, $this->getContainerDraftVersion($idContainer), MatomoConfigurationVariable::ID, 'Kept', $this->getNestedVariableParameters(0));

        try {
            $this->api->importContainerVersion($export, $this->idSite, $idContainer);
        } catch (ContainerTooLargeException $e) {
            $names = array_column($this->api->getContainerVariables($this->idSite, $idContainer, $this->getContainerDraftVersion($idContainer)), 'name');
            $this->assertSame(['Kept'], $names);
            return;
        }

        $this->fail('An expected exception has not been thrown');
    }

    public function test_updateContainerTag_restoresTheTagWhenTheUpdateMakesTheContainerTooLarge()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
        $idTag = $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, CustomHtmlTag::ID, 'Small', ['customHtml' => '<p>small</p>'], [$idTrigger]);

        try {
            $this->api->updateContainerTag(
                $this->idSite,
                $idContainer,
                $idContainerVersion,
                $idTag,
                'Large',
                ['customHtml' => str_repeat('{{Nested' . ($refusedLevel - 1) . '}}', self::NESTED_REFERENCES)],
                [$idTrigger]
            );
        } catch (ContainerTooLargeException $e) {
            $tag = $this->api->getContainerTag($this->idSite, $idContainer, $idContainerVersion, $idTag);
            $this->assertSame('Small', $tag['name']);
            $this->assertSame('<p>small</p>', $tag['parameters']['customHtml']);
            return;
        }

        $this->fail('An expected exception has not been thrown');
    }

    /**
     * @dataProvider getContexts
     */
    public function test_generate_aPreviewReleaseThatFailsLeavesTheLiveReleaseGenerated(string $contextClass)
    {
        $context = StaticContainer::get($contextClass);
        $idContainer = $this->api->addContainer($this->idSite, $context->getId(), 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $idLiveVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->storeTooLargeVariable($idDraftVersion);

        // the preview release is listed first, as when preview mode was enabled before the last publish to live
        $releasesDao = StaticContainer::get(ContainerReleaseDao::class);
        $releasesDao->releaseVersion($this->idSite, $idContainer, $idDraftVersion, Environment::ENVIRONMENT_PREVIEW, 'login', '2020-01-01 00:00:00');
        $releasesDao->releaseVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE, 'login', '2020-01-02 00:00:00');

        try {
            StaticContainer::get(Container::class)->generateContainer($this->idSite, $idContainer);
        } catch (ContainerTooLargeException $e) {
            $this->assertArrayHasKey($this->getReleasePath($context, $idContainer, Environment::ENVIRONMENT_LIVE), $this->getGeneratedFiles());
            return;
        }

        $this->fail('An expected exception has not been thrown');
    }

    public function getContexts(): array
    {
        return [
            'web' => [WebContext::class],
            'android' => [AndroidContext::class],
            'ios' => [iOSContext::class],
        ];
    }

    public function test_regenerateReleasedContainers_carriesOnAfterAContainerThatFails()
    {
        $context = StaticContainer::get(WebContext::class);
        $idContainers = [];
        $idVersions = [];
        foreach (['first', 'second'] as $name) {
            $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, $name);
            $idContainers[] = $idContainer;
            $idVersions[] = $this->getContainerDraftVersion($idContainer);
            StaticContainer::get(ContainerReleaseDao::class)->releaseVersion($this->idSite, $idContainer, end($idVersions), Environment::ENVIRONMENT_LIVE, 'login', '2020-01-01 00:00:00');
        }

        // containers are regenerated in no set order, so each is made to fail in turn
        foreach ([0, 1] as $failing) {
            $tooLarge = $this->storeTooLargeVariable($idVersions[$failing]);
            $storage = StaticContainer::get(StorageInterface::class);
            foreach (array_keys($this->getGeneratedFiles()) as $path) {
                $storage->delete($path);
            }

            (new TagManager())->regenerateReleasedContainers();

            $working = 1 - $failing;
            $files = $this->getGeneratedFiles();
            $this->assertArrayHasKey($this->getReleasePath($context, $idContainers[$working], Environment::ENVIRONMENT_LIVE), $files);
            $this->assertArrayNotHasKey($this->getReleasePath($context, $idContainers[$failing], Environment::ENVIRONMENT_LIVE), $files);

            StaticContainer::get(VariablesDao::class)->deleteContainerVariable($this->idSite, $idVersions[$failing], $tooLarge, '2020-01-02 00:00:00');
        }
    }

    public function test_copyTag_refusesACopyThatMakesTheDestinationTooLargeAndCopiesNothing()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'source');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, CustomJsFunctionVariable::ID, 'Extra', ['jsFunction' => 'function () { return 1; }']);
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'MyPageViewTrigger', [], [['actual' => 'Extra', 'comparison' => 'equals', 'expected' => '1']]);
        $idTag = $this->addLargestAccepted(function (int $references) use ($idContainer, $idContainerVersion, $refusedLevel, $idTrigger) {
            $customHtml = str_repeat('{{Nested' . ($refusedLevel - 1) . '}}', $references);
            return $this->api->addContainerTag($this->idSite, $idContainer, $idContainerVersion, CustomHtmlTag::ID, 'Large', ['customHtml' => $customHtml], [$idTrigger]);
        });

        $idDestinationContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'destination');
        $idDestinationVersion = $this->getContainerDraftVersion($idDestinationContainer);
        $copyTag = function () use ($idContainerVersion, $idTag, $idDestinationContainer) {
            $_GET = ['idSite' => $this->idSite];
            $_POST = [
                'nonce' => Nonce::getNonce(Controller::COPY_TAG_NONCE),
                'idDestinationSite' => $this->idSite,
                'idDestinationContainer' => $idDestinationContainer,
                'idTag' => $idTag,
                'idContainerVersion' => $idContainerVersion,
            ];
            return json_decode(StaticContainer::getContainer()->make(Controller::class)->copyTag(), true);
        };
        $this->assertTrue($copyTag()['isSuccess']);
        // copies reuse a trigger or variable of the same name, so free both names for the refused copy to bring them along
        $destinationTriggers = array_column($this->api->getContainerTriggers($this->idSite, $idDestinationContainer, $idDestinationVersion), 'idtrigger', 'name');
        $this->api->updateContainerTrigger($this->idSite, $idDestinationContainer, $idDestinationVersion, $destinationTriggers['MyPageViewTrigger'], 'Renamed');
        $destinationVariables = array_column($this->api->getContainerVariables($this->idSite, $idDestinationContainer, $idDestinationVersion), 'idvariable', 'name');
        $this->api->deleteContainerVariable($this->idSite, $idDestinationContainer, $idDestinationVersion, $destinationVariables['Extra']);
        $contents = $this->getContainerContents($idDestinationContainer, $idDestinationVersion);

        $this->assertSame(['isSuccess' => false, 'message' => Piwik::translate('TagManager_ErrorContainerTooLarge')], $copyTag());
        $this->assertSame($contents, $this->getContainerContents($idDestinationContainer, $idDestinationVersion));
    }

    public function test_copyVariable_refusesACopyWithinTheContainerThatMakesItTooLarge()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);
        $idVariable = $this->addLargestAccepted(function (int $references) use ($idContainer, $idContainerVersion, $refusedLevel) {
            $parameters = ['matomoUrl' => 'https://matomo.org', 'idSite' => $this->idSite, 'userId' => str_repeat('{{Nested' . ($refusedLevel - 1) . '}}', $references)];
            return $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, MatomoConfigurationVariable::ID, 'Large', $parameters);
        });
        $contents = $this->getContainerContents($idContainer, $idContainerVersion);

        $_GET = ['idSite' => $this->idSite];
        $_POST = [
            'nonce' => Nonce::getNonce(Controller::COPY_VARIABLE_NONCE),
            'idDestinationSite' => $this->idSite,
            'idDestinationContainer' => '',
            'idVariable' => $idVariable,
            'idContainerVersion' => $idContainerVersion,
        ];
        $response = json_decode(StaticContainer::getContainer()->make(Controller::class)->copyVariable(), true);

        $this->assertSame(['isSuccess' => false, 'message' => Piwik::translate('TagManager_ErrorContainerTooLarge')], $response);
        $this->assertSame($contents, $this->getContainerContents($idContainer, $idContainerVersion));
    }

    public function test_copyTrigger_refusesACopyWithinTheContainerThatMakesItTooLarge()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idContainerVersion);
        $idTrigger = $this->addLargestAccepted(function (int $references) use ($idContainer, $idContainerVersion, $refusedLevel) {
            $conditions = array_fill(0, $references, ['actual' => 'Nested' . ($refusedLevel - 1), 'comparison' => 'equals', 'expected' => '1']);
            return $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerVersion, PageViewTrigger::ID, 'Large', [], $conditions);
        });
        $contents = $this->getContainerContents($idContainer, $idContainerVersion);

        $_GET = ['idSite' => $this->idSite];
        $_POST = [
            'nonce' => Nonce::getNonce(Controller::COPY_TRIGGER_NONCE),
            'idDestinationSite' => $this->idSite,
            'idDestinationContainer' => '',
            'idTrigger' => $idTrigger,
            'idContainerVersion' => $idContainerVersion,
        ];
        $response = json_decode(StaticContainer::getContainer()->make(Controller::class)->copyTrigger(), true);

        $this->assertSame(['isSuccess' => false, 'message' => Piwik::translate('TagManager_ErrorContainerTooLarge')], $response);
        $this->assertSame($contents, $this->getContainerContents($idContainer, $idContainerVersion));
    }

    public function test_addContainerVariable_refusesATooLargeDraftWhileThePreviewShowsAnOlderVersion()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $idOlderVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'older');
        $this->api->enablePreviewMode($this->idSite, $idContainer, $idOlderVersion);

        $this->assertGreaterThan(0, $this->addNestedVariablesUntilRefused($idContainer, $idDraftVersion));
    }

    public function test_addContainerTag_isAcceptedWhileAVersionReleasedBeforeTheLimitIsOverIt()
    {
        $context = StaticContainer::get(WebContext::class);
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $idLiveVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->api->publishContainerVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE);
        // a previewed draft has every release regenerated on each change
        $this->api->enablePreviewMode($this->idSite, $idContainer, $idDraftVersion);
        $livePath = $this->getReleasePath($context, $idContainer, Environment::ENVIRONMENT_LIVE);
        $liveFile = $this->getGeneratedFiles()[$livePath];
        $this->storeTooLargeVariable($idLiveVersion);

        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idDraftVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
        $this->api->addContainerTag($this->idSite, $idContainer, $idDraftVersion, CustomHtmlTag::ID, 'MyTag', ['customHtml' => 'x'], [$idTrigger]);

        $this->assertSame(['MyTag'], $this->getContainerContents($idContainer, $idDraftVersion)['tags']);
        $this->assertSame($liveFile, $this->getGeneratedFiles()[$livePath]);
    }

    public function test_addContainerTrigger_writesAPlaceholderForAVersionOverTheLimitWhoseFileIsMissing()
    {
        $context = StaticContainer::get(WebContext::class);
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $idLiveVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->api->publishContainerVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE);
        // a previewed draft has every release regenerated on each change
        $this->api->enablePreviewMode($this->idSite, $idContainer, $idDraftVersion);
        $livePath = $this->getReleasePath($context, $idContainer, Environment::ENVIRONMENT_LIVE);
        $this->storeTooLargeVariable($idLiveVersion);
        StaticContainer::get(StorageInterface::class)->delete($livePath);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with($this->stringContains('serves an empty container'));
        StaticContainer::getContainer()->set(LoggerInterface::class, $logger);

        $this->api->addContainerTrigger($this->idSite, $idContainer, $idDraftVersion, PageViewTrigger::ID, 'MyPageViewTrigger');

        $this->assertNotEmpty($this->getGeneratedFiles()[$livePath] ?? '');
        // the fixture's innermost value, which only a regenerated file contains
        $this->assertStringNotContainsString($this->getNestedVariableParameters(0)['userId'], $this->getGeneratedFiles()[$livePath]);
    }

    /**
     * @dataProvider getMobileContexts
     */
    public function test_generateContainer_writesAnEmptyMobileContainerForAVersionOverTheLimitWhoseFileIsMissing(string $contextClass)
    {
        $context = StaticContainer::get($contextClass);
        $idContainer = $this->api->addContainer($this->idSite, $context->getId(), 'test');
        $idLiveVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->api->publishContainerVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE);
        $livePath = $this->getReleasePath($context, $idContainer, Environment::ENVIRONMENT_LIVE);
        $this->storeTooLargeVariable($idLiveVersion);
        StaticContainer::get(StorageInterface::class)->delete($livePath);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with($this->stringContains('serves an empty container'));
        StaticContainer::getContainer()->set(LoggerInterface::class, $logger);

        StaticContainer::get(Container::class)->generateContainer($this->idSite, $idContainer);

        $placeholder = json_decode($this->getGeneratedFiles()[$livePath] ?? '', true);
        $this->assertSame([Environment::ENVIRONMENT_LIVE, [], [], []], [$placeholder['environment'] ?? null, $placeholder['tags'] ?? null, $placeholder['triggers'] ?? null, $placeholder['variables'] ?? null]);
    }

    public function test_addContainerTrigger_regeneratesAReleaseOverTheLimitUpToTheStoredReleaseLimit()
    {
        $context = StaticContainer::get(WebContext::class);
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $idLiveVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->api->publishContainerVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE);
        // a previewed draft has every release regenerated on each change
        $this->api->enablePreviewMode($this->idSite, $idContainer, $idDraftVersion);
        // several rows of 1,000,000 rather than one of 7,000,000, which is over MySQL 5.7's default max_allowed_packet
        $parameters = ['matomoUrl' => 'https://matomo.org', 'idSite' => $this->idSite, 'userId' => str_repeat('x', 1000000)];
        for ($i = 0; $i < 7; $i++) {
            StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idLiveVersion, MatomoConfigurationVariable::ID, 'Legacy' . $i, $parameters, false, [], '2020-01-01 00:00:00');
        }
        try {
            $this->api->publishContainerVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE);
            $this->fail('The version is not over the limit for new releases');
        } catch (ContainerTooLargeException $e) {
            // only the release stored before that limit is regenerated
        }

        $this->api->addContainerTrigger($this->idSite, $idContainer, $idDraftVersion, PageViewTrigger::ID, 'MyPageViewTrigger');

        $this->assertStringContainsString($parameters['userId'], $this->getGeneratedFiles()[$this->getReleasePath($context, $idContainer, Environment::ENVIRONMENT_LIVE)]);
    }

    public function test_addContainerTrigger_keepsAStoredReleaseOverAConfiguredStoredReleaseLimit()
    {
        // set before the first container is generated, which resolves and caches the limits
        Config::getInstance()->TagManager = ['max_container_size' => '20000', 'max_stored_release_size' => '30000'];
        [$idContainer, $idDraftVersion, $livePath] = $this->publishAndPreviewWithLegacyVariable(str_repeat('y', 50000));
        $liveFile = $this->getGeneratedFiles()[$livePath];

        $this->api->addContainerTrigger($this->idSite, $idContainer, $idDraftVersion, PageViewTrigger::ID, 'MyPageViewTrigger');

        $this->assertSame($liveFile, $this->getGeneratedFiles()[$livePath]);
    }

    public function test_addContainerTrigger_keepsAStoredReleaseOverTheLimitWhenTheStorageDirEndsInASlash()
    {
        $storageDir = '/tmp/tagmanager-trailing-slash-test/';
        StaticContainer::getContainer()->set('TagManagerContainerStorageDir', $storageDir);
        StaticContainer::getContainer()->set(StorageInterface::class, new Filesystem());
        Config::getInstance()->TagManager = ['max_container_size' => '20000', 'max_stored_release_size' => '30000'];
        try {
            [$idContainer, $idDraftVersion, $livePath] = $this->publishAndPreviewWithLegacyVariable(str_repeat('y', 50000));
            $liveFile = file_get_contents($livePath);

            $this->api->addContainerTrigger($this->idSite, $idContainer, $idDraftVersion, PageViewTrigger::ID, 'MyPageViewTrigger');

            $this->assertSame($liveFile, file_get_contents($livePath));
        } finally {
            \Piwik\Filesystem::unlinkRecursive(PIWIK_DOCUMENT_ROOT . $storageDir, true);
        }
    }

    public function test_addContainerTrigger_keepsAStoredReleaseOverTheLimitWhenTheStorageMatchesWholeKeys()
    {
        // like Cloud's S3 storage, which lists keys without the document root and matches the pattern against the whole key
        StaticContainer::getContainer()->set(StorageInterface::class, new class extends Memory {
            public function find($sDir, $sPattern)
            {
                $keys = array_map(fn($key) => ltrim(substr($key, strlen(PIWIK_DOCUMENT_ROOT)), '/'), parent::find($sDir, '*'));
                return array_values(array_filter($keys, fn($key) => fnmatch($sPattern, $key)));
            }
        });
        Config::getInstance()->TagManager = ['max_container_size' => '20000', 'max_stored_release_size' => '30000'];
        [$idContainer, $idDraftVersion, $livePath] = $this->publishAndPreviewWithLegacyVariable(str_repeat('y', 50000));
        $liveFile = $this->getGeneratedFiles()[$livePath];

        $this->api->addContainerTrigger($this->idSite, $idContainer, $idDraftVersion, PageViewTrigger::ID, 'MyPageViewTrigger');

        $this->assertSame($liveFile, $this->getGeneratedFiles()[$livePath]);
    }

    public function test_addContainerTrigger_leavesTheFilesAloneWhenRefusedBeforeGenerating()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $idLiveVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->api->publishContainerVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE);
        $livePath = $this->getReleasePath(StaticContainer::get(WebContext::class), $idContainer, Environment::ENVIRONMENT_LIVE);
        // only a regeneration would write it again
        StaticContainer::get(StorageInterface::class)->delete($livePath);

        try {
            $this->api->addContainerTrigger($this->idSite, $idContainer, $idDraftVersion, PageViewTrigger::ID, '');
            $this->fail('A trigger without a name was accepted');
        } catch (\Exception $e) {
            // refused by validation
        }

        $this->assertArrayNotHasKey($livePath, $this->getGeneratedFiles());
    }

    public function test_addContainerTrigger_holdsAStoredReleaseToNoLessThanTheContainerLimit()
    {
        $legacyUserId = str_repeat('y', 50000);
        [$idContainer, $idDraftVersion, $livePath] = $this->publishAndPreviewWithLegacyVariable($legacyUserId);
        StaticContainer::getContainer()->set('TagManagerMaxStoredReleaseWeight', 1);

        $this->api->addContainerTrigger($this->idSite, $idContainer, $idDraftVersion, PageViewTrigger::ID, 'MyPageViewTrigger');

        $this->assertStringContainsString($legacyUserId, $this->getGeneratedFiles()[$livePath]);
    }

    /**
     * @dataProvider getInvalidWeightLimits
     */
    public function test_addContainerTrigger_rejectsAnInvalidLimit(string $entry, $limit)
    {
        [$idContainer, $idDraftVersion] = $this->publishAndPreviewWithLegacyVariable('x');
        StaticContainer::getContainer()->set($entry, $limit);

        $this->expectExceptionMessage("({$entry}) must be a positive integer.");
        $this->api->addContainerTrigger($this->idSite, $idContainer, $idDraftVersion, PageViewTrigger::ID, 'MyPageViewTrigger');
    }

    public function test_addContainerTrigger_rejectsAnEmptyIniLimit()
    {
        Config::getInstance()->TagManager = ['max_container_size' => ''];
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');

        $this->expectExceptionMessage('The [TagManager] max_container_size config setting (TagManagerMaxContainerWeight) must be a positive integer.');
        $this->api->addContainerTrigger($this->idSite, $idContainer, $this->getContainerDraftVersion($idContainer), PageViewTrigger::ID, 'MyPageViewTrigger');
    }

    public function getInvalidWeightLimits(): array
    {
        $limits = [];
        foreach (['TagManagerMaxContainerWeight', 'TagManagerMaxStoredReleaseWeight'] as $entry) {
            foreach (['zero' => 0, 'negative' => -1, 'non-numeric' => 'abc', 'fraction' => '1.5', 'boolean' => true, 'null' => null] as $name => $limit) {
                $limits[$entry . ' ' . $name] = [$entry, $limit];
            }
        }
        return $limits;
    }

    /**
     * Publishes a live version, adds a variable to it that its file lacks, and previews the draft so every change
     * regenerates the live release
     *
     * @return array{0: int, 1: int, 2: string} idContainer, draft idContainerVersion and the live release's path
     */
    private function publishAndPreviewWithLegacyVariable(string $userId): array
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $idLiveVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->api->publishContainerVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE);
        $this->api->enablePreviewMode($this->idSite, $idContainer, $idDraftVersion);
        $parameters = ['matomoUrl' => 'https://matomo.org', 'idSite' => $this->idSite, 'userId' => $userId];
        StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idLiveVersion, MatomoConfigurationVariable::ID, 'Legacy', $parameters, false, [], '2020-01-01 00:00:00');

        return [$idContainer, $idDraftVersion, $this->getReleasePath(StaticContainer::get(WebContext::class), $idContainer, Environment::ENVIRONMENT_LIVE)];
    }

    public function test_addContainerVariable_refusesTakingAPublishedVersionOverTheLimit()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idLiveVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->api->publishContainerVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE);

        $refusedLevel = $this->addNestedVariablesUntilRefused($idContainer, $idLiveVersion);

        $this->assertNotContains('Nested' . $refusedLevel, $this->getContainerContents($idContainer, $idLiveVersion)['variables']);
    }

    /**
     * @dataProvider getPreviewModes
     */
    public function test_aDraftOverTheLimitAcceptsChangesThatDoNotMakeItLarger(bool $previewDraft)
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        if ($previewDraft) {
            $this->api->enablePreviewMode($this->idSite, $idContainer, $idDraftVersion);
        }
        $idSmall = $this->api->addContainerVariable($this->idSite, $idContainer, $idDraftVersion, CustomJsFunctionVariable::ID, 'Small', ['jsFunction' => 'function () { return 1; }']);
        $idTooLarge = $this->storeTooLargeVariable($idDraftVersion);
        $tooLargeName = 'TooLarge' . $idDraftVersion . '_3';

        // a longer name would make the draft larger
        $this->api->updateContainerVariable($this->idSite, $idContainer, $idDraftVersion, $idSmall, 'Tiny', ['jsFunction' => 'function () { return 1; }']);
        $this->api->updateContainer($this->idSite, $idContainer, 'renamed');
        try {
            $this->api->addContainerVariable($this->idSite, $idContainer, $idDraftVersion, CustomJsFunctionVariable::ID, 'Larger', ['jsFunction' => 'function () { return "{{' . $tooLargeName . '}}"; }']);
            $this->fail('A change making the draft larger was accepted');
        } catch (ContainerTooLargeException $e) {
            // the draft only takes changes that bring it back under the limit
        }
        $this->api->deleteContainerVariable($this->idSite, $idContainer, $idDraftVersion, $idTooLarge);

        $variables = $this->getContainerContents($idContainer, $idDraftVersion)['variables'];
        $this->assertContains('Tiny', $variables);
        $this->assertNotContains('Larger', $variables);
        $this->assertNotContains($tooLargeName, $variables);
        $this->assertSame('renamed', $this->api->getContainer($this->idSite, $idContainer)['name']);
    }

    public function getPreviewModes(): array
    {
        return [
            'draft not previewed' => [false],
            'draft previewed' => [true],
        ];
    }

    public function test_publishContainerVersion_refusesAVersionOverTheLimitBeforeReleasingIt()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $idLiveVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->api->publishContainerVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE);
        $this->storeTooLargeVariable($idDraftVersion);
        $idTooLargeVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v2');
        $releasesDao = StaticContainer::get(ContainerReleaseDao::class);

        try {
            $this->api->publishContainerVersion($this->idSite, $idContainer, $idTooLargeVersion, Environment::ENVIRONMENT_LIVE);
            $this->fail('A version over the limit was published');
        } catch (ContainerTooLargeException $e) {
            // refused
        }
        try {
            $this->api->enablePreviewMode($this->idSite, $idContainer, $idDraftVersion);
            $this->fail('A version over the limit was previewed');
        } catch (ContainerTooLargeException $e) {
            // refused
        }

        $this->assertSame($idLiveVersion, (int) $releasesDao->getReleaseForContainerVersion($this->idSite, $idContainer, Environment::ENVIRONMENT_LIVE)['idcontainerversion']);
        $this->assertEmpty($releasesDao->getReleaseForContainerVersion($this->idSite, $idContainer, Environment::ENVIRONMENT_PREVIEW));
    }

    public function test_publishContainerVersion_isAcceptedWhileThePreviewedDraftIsOverTheLimit()
    {
        $context = StaticContainer::get(WebContext::class);
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $this->api->enablePreviewMode($this->idSite, $idContainer, $idDraftVersion);
        $idVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->storeTooLargeVariable($idDraftVersion);
        $livePath = $this->getReleasePath($context, $idContainer, Environment::ENVIRONMENT_LIVE);
        $placeholder = $this->getGeneratedFiles()[$livePath];

        $this->api->publishContainerVersion($this->idSite, $idContainer, $idVersion, Environment::ENVIRONMENT_LIVE);

        $release = StaticContainer::get(ContainerReleaseDao::class)->getReleaseForContainerVersion($this->idSite, $idContainer, Environment::ENVIRONMENT_LIVE);
        $this->assertSame($idVersion, (int) $release['idcontainerversion']);
        $this->assertNotSame($placeholder, $this->getGeneratedFiles()[$livePath]);
    }

    public function test_publishContainerVersion_generatesTheLiveFileWhileTheDraftIsReleasedOverTheLimit()
    {
        $context = StaticContainer::get(WebContext::class);
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $this->api->publishContainerVersion($this->idSite, $idContainer, $idDraftVersion, 'staging');
        // releases are generated in order of their date, and the live one is released within the same second
        Db::query('UPDATE ' . Common::prefixTable('tagmanager_container_release') . ' SET release_date = ? WHERE idcontainer = ?', ['2020-01-01 00:00:00', $idContainer]);
        $idVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->storeTooLargeVariable($idDraftVersion);
        $livePath = $this->getReleasePath($context, $idContainer, Environment::ENVIRONMENT_LIVE);
        $placeholder = $this->getGeneratedFiles()[$livePath];

        $this->api->publishContainerVersion($this->idSite, $idContainer, $idVersion, Environment::ENVIRONMENT_LIVE);

        $this->assertNotSame($placeholder, $this->getGeneratedFiles()[$livePath]);
    }

    public function test_updateContainerVersion_isAcceptedWhileThePreviewedDraftIsOverTheLimit()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $this->api->enablePreviewMode($this->idSite, $idContainer, $idDraftVersion);
        $idVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->storeTooLargeVariable($idDraftVersion);

        $this->api->updateContainerVersion($this->idSite, $idContainer, $idVersion, 'renamed');

        $this->assertSame('renamed', $this->api->getContainerVersion($this->idSite, $idContainer, $idVersion)['name']);
    }

    public function test_updateContainerVersion_refusesARenameThatGrowsADraftOverTheLimit()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $this->api->enablePreviewMode($this->idSite, $idContainer, $idDraftVersion);
        $this->storeTooLargeVariable($idDraftVersion);
        $name = $this->api->getContainerVersion($this->idSite, $idContainer, $idDraftVersion)['name'];

        try {
            $this->api->updateContainerVersion($this->idSite, $idContainer, $idDraftVersion, str_repeat('x', 50));
            $this->fail('A rename that grows the draft over the limit was accepted');
        } catch (ContainerTooLargeException $e) {
            // refused
        }

        $this->assertSame($name, $this->api->getContainerVersion($this->idSite, $idContainer, $idDraftVersion)['name']);
    }

    public function test_importContainerVersion_restoresADraftThatWasAlreadyOverTheLimit()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $this->storeTooLargeVariable($idDraftVersion);
        $versions = $this->api->getContainerVersions($this->idSite, $idContainer);

        try {
            $this->api->importContainerVersion(json_encode($this->api->exportContainerVersion($this->idSite, $idContainer)), $this->idSite, $idContainer, 'backup');
            $this->fail('A version over the limit was imported');
        } catch (ContainerTooLargeException $e) {
            // refused
        }

        // the backup is only deleted once the draft was restored
        $this->assertSame($versions, $this->api->getContainerVersions($this->idSite, $idContainer));
        $this->assertContains('TooLarge' . $idDraftVersion . '_3', $this->getContainerContents($idContainer, $idDraftVersion)['variables']);
    }

    public function test_updateContainer_leavesTheLiveFileUntouchedWhenRefused()
    {
        $context = StaticContainer::get(WebContext::class);
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $this->api->updateContainer($this->idSite, $idContainer, 'test', '', 1);
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $idLiveVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
        $this->api->publishContainerVersion($this->idSite, $idContainer, $idLiveVersion, Environment::ENVIRONMENT_LIVE);
        $this->api->enablePreviewMode($this->idSite, $idContainer, $idDraftVersion);
        $livePath = $this->getReleasePath($context, $idContainer, Environment::ENVIRONMENT_LIVE);
        $liveFile = $this->getGeneratedFiles()[$livePath];
        // stored without the API that refuses it, as a draft from before recursion was detected could have it
        StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idDraftVersion, MatomoConfigurationVariable::ID, 'Loop', ['matomoUrl' => 'https://matomo.org', 'idSite' => $this->idSite, 'userId' => '{{Loop}}'], false, [], '2020-01-01 00:00:00');

        try {
            // the live release is generated with the new setting before the draft's preview fails
            $this->api->updateContainer($this->idSite, $idContainer, 'test', '', 0);
            $this->fail('A change to a container that cannot be generated was accepted');
        } catch (EntityRecursionException $e) {
            // refused
        }

        $this->assertSame(1, (int) $this->api->getContainer($this->idSite, $idContainer)['ignoreGtmDataLayer']);
        $this->assertSame($liveFile, $this->getGeneratedFiles()[$livePath]);
    }

    public function test_updateContainerVariable_leavesTheStoredVariableUntouchedWhenRefused()
    {
        $idContainerVersion = $this->addContainerWithLargeVariable('Large');
        $dao = StaticContainer::get(VariablesDao::class);
        $idVariable = $dao->createVariable($this->idSite, $idContainerVersion, CustomJsFunctionVariable::ID, 'Small', ['jsFunction' => 'function () { return 1; }'], false, [], '2020-01-01 00:00:00');
        $stored = $dao->getContainerVariable($this->idSite, $idContainerVersion, $idVariable);

        try {
            $this->api->updateContainerVariable($this->idSite, $this->largeVariableContainer, $idContainerVersion, $idVariable, 'Expanded', ['jsFunction' => 'function () { return {{Large}}; }']);
            $this->fail('An expected exception has not been thrown');
        } catch (ContainerTooLargeException $e) {
            // refused
        }

        $this->assertSame($stored, $dao->getContainerVariable($this->idSite, $idContainerVersion, $idVariable));
    }

    /**
     * Adds a container whose draft holds a constant of 40000 characters, under a limit of 70000 unless one is set
     *
     * @return int the draft version id; the container id is in largeVariableContainer
     */
    private function addContainerWithLargeVariable(string $name): int
    {
        if (empty(Config::getInstance()->TagManager['max_container_size'])) {
            Config::getInstance()->TagManager = ['max_container_size' => '70000'];
        }
        $this->largeVariableContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($this->largeVariableContainer);
        // stored without the API, as the API limits a constant to a shorter value
        StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idContainerVersion, 'Constant', $name, ['constantValue' => str_repeat('x', 40000)], false, [], '2020-01-01 00:00:00');
        return $idContainerVersion;
    }

    /**
     * @dataProvider getCustomFunctionVariableTypes
     */
    public function test_generate_expandsEachMacroOfACustomFunctionOnItsOwn(string $type, string $functionStart)
    {
        [$idContainer, $idContainerVersion] = $this->addPreviewedContainer();
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, $type, 'Custom', [
            'jsFunction' => $functionStart . ' /* bodyStart */ var title = {{PageTitle}}; var host = {{PageHostname}}; return title + host; /* bodyEnd */ }',
        ]);
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, 'Constant', 'PageTitle}}; var host = {{PageHostname', ['constantValue' => 'other']);

        $body = $this->getGeneratedFunctionBody($idContainer);

        $macros = $this->getPreConfiguredMacros();
        $this->assertSame(' var title = ' . $macros['{{PageTitle}}'] . '; var host = ' . $macros['{{PageHostname}}'] . '; return title + host; ', $body);
    }

    public function getCustomFunctionVariableTypes(): array
    {
        return [
            'custom JS function' => [CustomJsFunctionVariable::ID, 'function () {'],
            'custom request processing' => [CustomRequestProcessingVariable::ID, 'function(request){'],
        ];
    }

    /**
     * @dataProvider getMacrosInsideStrings
     */
    public function test_generate_keepsTheCodeAroundAMacroInsideAString(string $before, string $after, string $constantValue)
    {
        [$idContainer, $idContainerVersion] = $this->addPreviewedContainer();
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, CustomJsFunctionVariable::ID, 'Custom', [
            'jsFunction' => 'function () { /* bodyStart */' . $before . '{{Amount}}' . $after . '/* bodyEnd */ }',
        ]);
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, 'Constant', 'Amount', ['constantValue' => $constantValue]);

        $body = $this->getGeneratedFunctionBody($idContainer);

        // the macro is expanded to code without quotes, backticks or dollar signs, which can't end the string it is in
        $this->assertMatchesRegularExpression('/^' . preg_quote($before, '/') . '[\w(), ]+' . preg_quote($after, '/') . '$/', $body);
        $this->assertStringNotContainsString($constantValue, $body);
    }

    public function getMacrosInsideStrings(): array
    {
        $strings = [
            'single-quoted string' => [" var label = 'Amount: ", "'; return label; "],
            'double-quoted string' => [' var label = "Amount: ', '"; return label; '],
            'template literal' => [' var label = `Amount: ', '`; return label; '],
        ];
        $values = [
            'quotes' => "'\"`);window.injected = 1;('",
            'template placeholder' => '${window.injected = 1}',
            'markup' => '</script><script>window.injected = 1</script>',
            'line separators and multibyte' => "\u{2028}\u{2029}é€😀",
            'longest accepted' => str_repeat("');", 166),
        ];

        $cases = [];
        foreach ($strings as $stringName => [$before, $after]) {
            foreach ($values as $valueName => $value) {
                $cases[$stringName . ', ' . $valueName] = [$before, $after, $value];
            }
        }
        return $cases;
    }

    public function test_generate_definesEachVariableAnExpandedCustomFunctionUses()
    {
        [$idContainer, $idContainerVersion] = $this->addPreviewedContainer();
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, 'Constant', 'Amount', ['constantValue' => 'amountValue']);
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, 'Constant', 'NotReferenced', ['constantValue' => 'notReferencedValue']);
        $this->api->addContainerVariable($this->idSite, $idContainer, $idContainerVersion, CustomJsFunctionVariable::ID, 'Custom', [
            'jsFunction' => 'function () { /* bodyStart */ return {{Amount}} + {{PageTitle}}; /* bodyEnd */ }',
        ]);

        $files = $this->generatePreviewFiles($idContainer);
        $js = $files['preview'];
        $body = $this->getGeneratedFunctionBody($idContainer);

        // the only stored variable the function uses is called by its index, and that index is defined in the file
        $this->assertSame(1, preg_match_all('/(\w+)\((\d+), parameters, TagManager\)/', $body, $calls, PREG_SET_ORDER));
        [, $function, $index] = $calls[0];
        $this->assertStringContainsString('function ' . $function . '(index, parameters, TagManager)', $js);
        $this->assertMatchesRegularExpression('/var ' . $function . 's = \{' . $index . ':\{"name":"Amount",[^\n]*"constantValue":"amountValue"/', $js);
        $this->assertStringNotContainsString(':{"name":"NotReferenced"', $js);
    }

    /**
     * @dataProvider getVariableNamesKeptByVersions
     */
    public function test_createContainerVersion_keepsTheVariableNamesOfTheDraft(string $name)
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        $this->api->addContainerVariable($this->idSite, $idContainer, $idDraftVersion, 'Constant', $name, ['constantValue' => 'x']);
        $draftNames = $this->getContainerContents($idContainer, $idDraftVersion)['variables'];

        $idVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');

        $this->assertSame($draftNames, $this->getContainerContents($idContainer, $idVersion)['variables']);
    }

    public function getVariableNamesKeptByVersions(): array
    {
        // the API decodes a name once when it is added, so these drafts hold %7D%7D and ++
        return [
            'percent-encoded sequence' => ['Encoded%257D%257D'],
            'plus signs' => ['C%2B%2B'],
            'quotes and ampersand' => ['Tom\'s & "Jerry"'],
        ];
    }

    /**
     * @dataProvider getStoredVariableNamesKeptByVersions
     */
    public function test_createContainerVersion_keepsStoredVariableNamesExactly(string $name)
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        // stored without the API, as data written before its input handling was in place can be
        StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idDraftVersion, 'Constant', $name, ['constantValue' => 'x'], false, [], '2020-01-01 00:00:00');

        $idVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');

        $this->assertSame([$name], $this->getContainerContents($idContainer, $idVersion)['variables']);
    }

    /**
     * @dataProvider getStoredVariableNamesKeptByVersions
     */
    public function test_copyContainer_keepsStoredVariableNamesExactly(string $name)
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idDraftVersion, 'Constant', $name, ['constantValue' => 'x'], false, [], '2020-01-01 00:00:00');

        $idCopy = StaticContainer::get(Container::class)->copyContainer($this->idSite, $idContainer);

        $this->assertSame([$name], $this->getContainerContents($idCopy, $this->getContainerDraftVersion($idCopy))['variables']);
    }

    /**
     * @dataProvider getStoredVariableNamesKeptByVersions
     */
    public function test_importContainerVersion_keepsStoredVariableNamesOfTheRestoredDraftExactly(string $name)
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idDraftVersion, 'Constant', $name, ['constantValue' => 'x'], false, [], '2020-01-01 00:00:00');
        // the draft is emptied before the import starts, and the import then fails on the tag without a fire trigger
        $failingImport = json_encode([
            'context' => WebContext::ID,
            'tags' => [[
                'type' => CustomHtmlTag::ID,
                'name' => 'Tag without fire trigger',
                'description' => '',
                'parameters' => ['customHtml' => '<p></p>'],
                'fire_trigger_ids' => [],
                'block_trigger_ids' => [],
                'fire_limit' => 'unlimited',
                'fire_delay' => 0,
                'priority' => 999,
                'start_date' => null,
                'end_date' => null,
            ]],
            'triggers' => [],
            'variables' => [],
        ]);

        try {
            $this->api->importContainerVersion($failingImport, $this->idSite, $idContainer);
            $this->fail('An expected exception has not been raised');
        } catch (\Exception $e) {
            $this->assertStringStartsWith('Fire Trigger: A value needs to be provided.', $e->getMessage());
        }

        $this->assertSame([$name], $this->getContainerContents($idContainer, $idDraftVersion)['variables']);
    }

    /**
     * @dataProvider getPathsKeepingStoredValues
     */
    public function test_keepsStoredReferencesToAVariableAsTheyAre(string $path)
    {
        $name = 'Amp&amp;';
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        // stored without the API, as data written before its input handling was in place can be
        StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idDraftVersion, 'Constant', $name, ['constantValue' => 'x &amp; y'], false, [['match_value' => 'a &amp; b', 'comparison' => 'equals', 'out_value' => 'c &amp; d']], '2020-01-01 00:00:00');
        StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idDraftVersion, CustomJsFunctionVariable::ID, 'Function', ['jsFunction' => 'function () { return {{' . $name . '}}; }'], false, [], '2020-01-01 00:00:00');
        $idTrigger = StaticContainer::get(TriggersDao::class)->createTrigger($this->idSite, $idDraftVersion, PageViewTrigger::ID, 'Trigger', [], [['comparison' => 'equals', 'actual' => $name, 'expected' => 'x']], '2020-01-01 00:00:00');
        StaticContainer::get(TagsDao::class)->createTag($this->idSite, $idDraftVersion, CustomHtmlTag::ID, 'Tag', ['customHtml' => '<p>{{' . $name . '}}</p>', 'htmlPosition' => 'bodyEnd'], [$idTrigger], [], 'unlimited', 0, 999, null, null, '2020-01-01 00:00:00');
        $expected = $this->getStoredValues($this->api->exportContainerVersion($this->idSite, $idContainer));

        if ($path === 'version') {
            $idVersion = $this->api->createContainerVersion($this->idSite, $idContainer, 'v1');
            $exported = $this->api->exportContainerVersion($this->idSite, $idContainer, $idVersion);
        } elseif ($path === 'copy') {
            $idCopy = StaticContainer::get(Container::class)->copyContainer($this->idSite, $idContainer);
            $exported = $this->api->exportContainerVersion($this->idSite, $idCopy);
        } else {
            try {
                // fails on the tag without a fire trigger after the draft was emptied, so the draft is restored
                $this->api->importContainerVersion(json_encode(['context' => WebContext::ID, 'tags' => [array_merge($this->api->exportContainerVersion($this->idSite, $idContainer)['tags'][0], ['fire_trigger_ids' => []])], 'triggers' => [], 'variables' => []]), $this->idSite, $idContainer);
                $this->fail('An expected exception has not been raised');
            } catch (\Exception $e) {
                $this->assertStringStartsWith('Fire Trigger: A value needs to be provided.', $e->getMessage());
            }
            $exported = $this->api->exportContainerVersion($this->idSite, $idContainer);
        }

        $this->assertSame($expected, $this->getStoredValues($exported));
    }

    public function test_importContainerVersion_keepsPercentSequencesInTheVariableNamesOfAFile()
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idDraftVersion = $this->getContainerDraftVersion($idContainer);
        // the API decodes a name once when it is added, so this one is saved as Pct%41
        $this->api->addContainerVariable($this->idSite, $idContainer, $idDraftVersion, 'Constant', 'Pct%2541', ['constantValue' => 'x']);
        $file = json_encode($this->api->exportContainerVersion($this->idSite, $idContainer));

        $this->api->importContainerVersion($file, $this->idSite, $idContainer);

        $this->assertSame(['Pct%41'], $this->getContainerContents($idContainer, $idDraftVersion)['variables']);
    }

    public function getPathsKeepingStoredValues(): array
    {
        return [
            'creating a version' => ['version'],
            'copying a container' => ['copy'],
            'restoring the draft' => ['restore'],
        ];
    }

    private function getStoredValues(array $exported): array
    {
        $values = [];
        foreach (['variables', 'triggers', 'tags'] as $type) {
            foreach ($exported[$type] as $entity) {
                $values[$type][$entity['name']] = [$entity['parameters'], $entity['conditions'] ?? null, $entity['lookup_table'] ?? null];
            }
            ksort($values[$type]);
        }
        return $values;
    }

    public function getStoredVariableNamesKeptByVersions(): array
    {
        return [
            'entity of an ampersand' => ['A&amp;B'],
            'entity of a quote' => ['A&#039;B'],
            'entity of a brace' => ['A&#125;&#125;'],
            'percent-encoded sequence' => ['A%7D%7D'],
            'surrounding spaces' => [' A '],
        ];
    }

    /**
     * @return array{string, int} the container id and its draft version id, with preview mode enabled
     */
    private function addPreviewedContainer(): array
    {
        $idContainer = $this->api->addContainer($this->idSite, WebContext::ID, 'test');
        $idContainerVersion = $this->getContainerDraftVersion($idContainer);
        $this->api->enablePreviewMode($this->idSite, $idContainer);
        return [$idContainer, $idContainerVersion];
    }

    /**
     * The compiled code of the function between its bodyStart and bodyEnd comments, as the preview container holds it
     */
    private function getGeneratedFunctionBody(string $idContainer): string
    {
        $files = $this->generatePreviewFiles($idContainer);

        $this->assertSame(1, preg_match('~/\* bodyStart \*/(.*?)/\* bodyEnd \*/~s', $files['preview'], $match), 'the function is in the preview container');
        return $match[1];
    }

    /**
     * @return array{preview: string} the generated preview container
     */
    private function generatePreviewFiles(string $idContainer): array
    {
        $container = $this->api->getContainer($this->idSite, $idContainer);
        $previewPath = StaticContainer::get(WebContext::class)->getJsTargetPath($this->idSite, $idContainer, Environment::ENVIRONMENT_PREVIEW, $container['created_date']);
        $files = StaticContainer::get(Container::class)->generateContainer($this->idSite, $idContainer);

        return ['preview' => $files[$previewPath]];
    }

    /**
     * @return array<string, string> the code each pre-configured {{macro}} expands to in a custom function
     */
    private function getPreConfiguredMacros(): array
    {
        $response = StaticContainer::get(WebContext::class)->getPreConfiguredVariablesJSCodeResponse(WebContext::ID);
        return array_combine($response['keys'], $response['values']);
    }

    /**
     * Adds an entity with as many references to the largest nested variable as the container accepts, so that it is
     * refused with twice as many
     */
    private function addLargestAccepted(callable $add): int
    {
        for ($references = self::NESTED_REFERENCES; $references > 1; $references = intdiv($references, 2)) {
            try {
                return $add($references);
            } catch (ContainerTooLargeException $e) {
                // NESTED_REFERENCES references are as large as the refused nested variable, so this is reached at least once
            }
        }

        $this->fail('Every entity was refused as too large');
    }

    /**
     * @return array<string, string[]>
     */
    private function getContainerContents(string $idContainer, int $idContainerVersion): array
    {
        return [
            'tags' => array_column($this->api->getContainerTags($this->idSite, $idContainer, $idContainerVersion), 'name'),
            'triggers' => array_column($this->api->getContainerTriggers($this->idSite, $idContainer, $idContainerVersion), 'name'),
            'variables' => array_column($this->api->getContainerVariables($this->idSite, $idContainer, $idContainerVersion), 'name'),
        ];
    }

    /**
     * Stores, without the API that refuses them, variables nested deep enough to make the container too large
     *
     * @return int the id of the outermost variable
     */
    private function storeTooLargeVariable(int $idContainerVersion): int
    {
        $dao = StaticContainer::get(VariablesDao::class);
        $prefix = 'TooLarge' . $idContainerVersion . '_';
        for ($level = 0; $level <= 3; $level++) {
            $idVariable = $dao->createVariable($this->idSite, $idContainerVersion, MatomoConfigurationVariable::ID, $prefix . $level, $this->getNestedVariableParameters($level, $prefix), false, [], '2020-01-01 00:00:00');
        }
        return $idVariable;
    }

    /**
     * @return array<string, string>
     */
    private function getGeneratedFiles(): array
    {
        return \Closure::bind(function () {
            return $this->content;
        }, StaticContainer::get(StorageInterface::class), Memory::class)();
    }

    private function getReleasePath(BaseContext $context, string $idContainer, string $environment): string
    {
        $container = $this->api->getContainer($this->idSite, $idContainer);
        return PIWIK_DOCUMENT_ROOT . $context->getJsTargetPath($this->idSite, $idContainer, $environment, $container['created_date']);
    }

    /**
     * Adds variables Nested0, Nested1, … each referencing the one before it, until the API refuses one as too large
     *
     * @return int the level of the refused variable
     */
    private function addNestedVariablesUntilRefused(string $idContainer, int $idContainerVersion, string $referencePrefix = 'Nested'): int
    {
        for ($level = 0; $level < 10; $level++) {
            try {
                $this->api->addContainerVariable(
                    $this->idSite,
                    $idContainer,
                    $idContainerVersion,
                    MatomoConfigurationVariable::ID,
                    'Nested' . $level,
                    $this->getNestedVariableParameters($level, $referencePrefix)
                );
            } catch (ContainerTooLargeException $e) {
                $this->assertGreaterThan(0, $level);
                return $level;
            }
        }

        $this->fail('No variable was refused as too large');
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function getLargeConditions(int $refusedLevel): array
    {
        $condition = ['actual' => 'Nested' . ($refusedLevel - 1), 'comparison' => 'equals', 'expected' => 'x'];
        return array_fill(0, self::NESTED_REFERENCES, $condition);
    }

    /**
     * @return array<string, mixed>
     */
    private function getNestedVariableParameters(int $level, string $referencePrefix = 'Nested'): array
    {
        $userId = $level === 0 ? str_repeat('x', 500) : str_repeat('{{' . $referencePrefix . ($level - 1) . '}}', self::NESTED_REFERENCES);
        return ['matomoUrl' => 'https://matomo.org', 'idSite' => $this->idSite, 'userId' => $userId];
    }
}
