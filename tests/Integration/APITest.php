<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration;

use Piwik\Common;
use Piwik\Container\StaticContainer;
use Piwik\Db;
use Piwik\Http\BadRequestException;
use Piwik\Piwik;
use Piwik\Plugins\TagManager\Access\Capability\PublishLiveContainer;
use Piwik\Plugins\TagManager\Access\Capability\UseCustomTemplates;
use Piwik\Plugins\TagManager\API;
use Piwik\Plugins\TagManager\Context\WebContext;
use Piwik\Plugins\TagManager\Dao\TagsDao;
use Piwik\Plugins\TagManager\Dao\VariablesDao;
use Piwik\Plugins\TagManager\Model\Environment;
use Piwik\Plugins\TagManager\Template\Tag\CustomHtmlTag;
use Piwik\Plugins\TagManager\Template\Trigger\WindowLoadedTrigger;
use Piwik\Plugins\TagManager\Template\Variable\CustomJsFunctionVariable;
use Piwik\Plugins\TagManager\tests\Fixtures\TagManagerFixture;
use Piwik\Plugins\TagManager\tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Plugins\TagManager\tests\Framework\Mock\FakeAccessTagManager;
use Piwik\Site;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;

/**
 * @group TagManager
 * @group APITest
 * @group API
 * @group Plugins
 */
class APITest extends IntegrationTestCase
{
    /**
     * @var int
     */
    private $idSite;

    private $idContainer;
    private $idContainerQuotes;
    private $idContainerDraftOnly;
    private $idContainerDraftVersion;
    private $idLiveContainerVersion;

    /**
     * @var API
     */
    private $api;

    /**
     * @var TagManagerFixture
     */
    private $tagFixture;

    public function test_getAvailableContexts_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasSomeViewAccess');

        $this->setAnonymousUser();
        $this->api->getAvailableContexts();
    }

    public function test_getAvailableContexts_success()
    {
        $this->setUser();
        $this->assertNotEmpty($this->api->getAvailableContexts());
    }

    public function test_getAvailableEnvironments_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasSomeViewAccess');

        $this->setAnonymousUser();
        $this->api->getAvailableEnvironments();
    }

    public function test_getAvailableEnvironments_success()
    {
        $this->setUser();
        $this->assertNotEmpty($this->api->getAvailableEnvironments());
    }

    public function test_getAvailableTagFireLimits_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasSomeViewAccess');

        $this->setAnonymousUser();
        $this->api->getAvailableTagFireLimits();
    }

    public function test_getAvailableTagFireLimits_success()
    {
        $this->setUser();
        $this->assertNotEmpty($this->api->getAvailableTagFireLimits());
    }

    public function test_getAvailableComparisons_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasSomeViewAccess');

        $this->setAnonymousUser();
        $this->api->getAvailableComparisons();
    }

    public function test_getAvailableComparisons_success()
    {
        $this->setUser();
        $this->assertNotEmpty($this->api->getAvailableComparisons());
    }

    public function test_getAvailableTagTypesInContext_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasSomeViewAccess');

        $this->setAnonymousUser();
        $this->api->getAvailableTagTypesInContext(WebContext::ID);
    }

    public function test_getAvailableTagTypesInContext_whenNotValidIdContext()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The context "foobar" is not supported');

        $this->setUser();
        $this->api->getAvailableTagTypesInContext('foobar');
    }

    public function test_getAvailableTagTypesInContext_success()
    {
        $this->assertNotEmpty($this->api->getAvailableTagTypesInContext(WebContext::ID));
    }

    public function test_getAvailableTriggerTypesInContext_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasSomeViewAccess');

        $this->setAnonymousUser();
        $this->api->getAvailableTriggerTypesInContext(WebContext::ID);
    }

    public function test_getAvailableTriggerTypesInContext_whenNotValidIdContext()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The context "foobar" is not supported');

        $this->setUser();
        $this->api->getAvailableTriggerTypesInContext('foobar');
    }

    public function test_getAvailableTriggerTypesInContext_success()
    {
        $this->assertNotEmpty($this->api->getAvailableTriggerTypesInContext(WebContext::ID));
    }

    public function test_getAvailableVariableTypesInContext_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasSomeViewAccess');

        $this->setAnonymousUser();
        $this->api->getAvailableVariableTypesInContext(WebContext::ID);
    }

    public function test_getAvailableVariableTypesInContext_whenNotValidIdContext()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The context "foobar" is not supported');

        $this->setUser();
        $this->api->getAvailableVariableTypesInContext('foobar');
    }

    public function test_getAvailableVariableTypesInContext_success()
    {
        $this->assertNotEmpty($this->api->getAvailableVariableTypesInContext(WebContext::ID));
    }

    public function test_getContainers_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainers($this->idSite);
    }

    public function test_getContainers_success()
    {
        $this->setUser();
        $this->assertNotEmpty($this->api->getContainers($this->idSite));
    }

    public function test_getContainerVersions_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerVersions($this->idSite, $this->idContainer);
    }

    public function test_getContainerVersions_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerVersions($this->idSite, 9999);
    }

    public function test_getContainerVersions_success()
    {
        $this->setUser();
        $this->assertNotEmpty($this->api->getContainerVersions($this->idSite, $this->idContainer));
    }

    public function test_getContainerVersion_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerVersion($this->idSite, $this->idContainer, $this->idContainerDraftVersion);
    }

    public function test_getContainerVersion_shouldFailWhenContainerVersionNotExists()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerVersion($this->idSite, $this->idContainer, 9999);
    }

    public function test_getContainerVersion_success()
    {
        $this->setUser();
        $this->assertNotEmpty($this->api->getContainerVersion($this->idSite, $this->idContainer, $this->idContainerDraftVersion));
    }

    public function test_deleteContainer_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->deleteContainer($this->idSite, $this->idContainer);
    }

    public function test_deleteContainer_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('foobar');

        $this->api->deleteContainer($this->idSite, 'foobar');
    }

    public function test_deleteContainer_success()
    {
        // This test case actually doesn't have any assertions, but the fixture already performs some when it is set up.
        // self::expectNotToPerformAssertions();

        $this->api->deleteContainer($this->idSite, $this->idContainer);
    }

    public function test_deleteContainer_shouldFailWhenWriteUserTargetsLiveReleasedContainer()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_publish_live_container Fake exception');

        $this->setWriteUser();
        $this->api->deleteContainer($this->idSite, $this->idContainer);
    }

    public function test_deleteContainer_shouldSucceedWhenWriteUserTargetsDraftOnlyContainer()
    {
        $this->setWriteUser();
        $this->api->deleteContainer($this->idSite, $this->idContainerDraftOnly);

        $this->setAdminUser();
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage($this->idContainerDraftOnly);
        $this->api->getContainer($this->idSite, $this->idContainerDraftOnly);
    }

    public function test_deleteContainer_shouldFailWhenAVersionHasCustomTemplateAndUserHasNoCustomTemplatesCapability()
    {
        // regression: a container must not be deletable around a custom template the user cannot delete directly.
        // container1 holds a CustomHtml tag in its draft and in several of its versions
        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));

        try {
            $this->api->deleteContainer($this->idSite, $this->idContainer);
            $this->fail('An expected exception has not been raised');
        } catch (\Piwik\NoAccessException $e) {
            $this->assertStringContainsString('tagmanager_use_custom_templates', $e->getMessage());
        }

        $this->setSuperUser();
        $this->assertNotEmpty($this->api->getContainer($this->idSite, $this->idContainer));
    }

    public function test_deleteContainer_shouldFailWhenOnlyTheDraftHasCustomTemplateAndUserHasNoCustomTemplatesCapability()
    {
        // the draft is stored separately from the versions, so it needs to be covered as well
        $this->api->addContainerVariable($this->idSite, $this->idContainerDraftOnly, $this->tagFixture->idContainer3DraftVersion, CustomJsFunctionVariable::ID, 'myCustomJs', array('jsFunction' => 'function () { return 1; }'));

        $this->setWriteUser();

        try {
            $this->api->deleteContainer($this->idSite, $this->idContainerDraftOnly);
            $this->fail('An expected exception has not been raised');
        } catch (\Piwik\NoAccessException $e) {
            $this->assertStringContainsString('tagmanager_use_custom_templates', $e->getMessage());
        }

        $this->setSuperUser();
        $this->assertNotEmpty($this->api->getContainer($this->idSite, $this->idContainerDraftOnly));
    }

    public function test_deleteContainer_shouldSucceedWithCustomTemplateWhenHavingCustomTemplatesCapability()
    {
        $this->api->addContainerVariable($this->idSite, $this->idContainerDraftOnly, $this->tagFixture->idContainer3DraftVersion, CustomJsFunctionVariable::ID, 'myCustomJs', array('jsFunction' => 'function () { return 1; }'));

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));

        $this->api->deleteContainer($this->idSite, $this->idContainerDraftOnly);

        $this->setSuperUser();
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage($this->idContainerDraftOnly);
        $this->api->getContainer($this->idSite, $this->idContainerDraftOnly);
    }

    public function test_publishContainerVersion_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->publishContainerVersion($this->idSite, $this->idContainer, $this->idContainerDraftVersion, Environment::ENVIRONMENT_LIVE);
    }

    public function test_publishContainerVersion_shouldFailWhenHavingOnlyAdminAccess()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setAdminUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array());
        $this->api->publishContainerVersion($this->idSite, $this->idContainer, $this->idContainerDraftVersion, Environment::ENVIRONMENT_PREVIEW);
    }

    public function test_publishContainerVersion_shouldFailWhenContainerVersionDoesNotExist()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->api->publishContainerVersion($this->idSite, $this->idContainer, 99999, Environment::ENVIRONMENT_LIVE);
    }

    public function test_publishContainerVersion_shouldFailWhenEnvironmentNameIsInvalid()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The environment "foobar" does not exist');
        $this->expectExceptionCode(404);

        $this->api->publishContainerVersion($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'foobar');
    }

    public function test_publishContainerVersion_shouldFailWhenNotHavingPublishLiveCapability()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_publish_live_container Fake exception');

        $this->setWriteUser();
        $this->api->publishContainerVersion($this->idSite, $this->idContainer, $this->idContainerDraftVersion, Environment::ENVIRONMENT_LIVE);
    }

    public function test_publishContainerVersion_shouldFailForAdmin()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        $this->api->publishContainerVersion($this->idSite, $this->idContainer, $this->idContainerDraftVersion, Environment::ENVIRONMENT_PREVIEW);
    }

    public function test_publishContainerVersion_shouldSucceedForPublishLiveCapability()
    {
        // This test case actually doesn't have any assertions, but the fixture already performs some when it is set up.
        // self::expectNotToPerformAssertions();

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(
            UseCustomTemplates::ID => array($this->idSite),
            PublishLiveContainer::ID => array($this->idSite),
        );
        $this->api->publishContainerVersion($this->idSite, $this->idContainer, $this->idContainerDraftVersion, Environment::ENVIRONMENT_LIVE);
    }

    public function test_addContainer_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->addContainer($this->idSite, WebContext::ID, 'TheName');
    }

    public function test_addContainer_shouldFailWhenContextDoesNotExist()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The context "foobar" is not supported');

        $this->api->addContainer($this->idSite, 'foobar', 'TheName');
    }

    public function test_updateContainer_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->updateContainer($this->idSite, $this->idContainer, 'TheName');
    }

    public function test_updateContainer_shouldFailWhenContainerVersionDoesNotExist()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "9999" does not exist');
        $this->expectExceptionCode(404);

        $this->api->updateContainer($this->idSite, '9999', 'TheName');
    }

    public function test_updateContainer_shouldFailWhenWriteUserTargetsLiveReleasedContainer()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_publish_live_container Fake exception');

        $this->setWriteUser();
        $this->api->updateContainer($this->idSite, $this->idContainer, 'TheName', '', 1, 0, 1);
    }

    public function test_updateContainer_shouldSucceedWhenWriteUserTargetsDraftOnlyContainer()
    {
        $this->setWriteUser();
        $this->api->updateContainer($this->idSite, $this->idContainerDraftOnly, 'TheName', '', 1, 0, 1);

        $container = $this->api->getContainer($this->idSite, $this->idContainerDraftOnly);
        $this->assertSame('TheName', $container['name']);
        $this->assertEquals(1, $container['ignoreGtmDataLayer']);
        $this->assertEquals(1, $container['activelySyncGtmDataLayer']);
    }

    public function test_updateContainer_shouldSucceedWhenWriteUserHasPublishLiveCapability()
    {
        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(
            PublishLiveContainer::ID => array($this->idSite),
        );

        $this->api->updateContainer($this->idSite, $this->idContainer, 'TheName', '', 1, 0, 1);

        $container = $this->api->getContainer($this->idSite, $this->idContainer);
        $this->assertSame('TheName', $container['name']);
        $this->assertEquals(1, $container['ignoreGtmDataLayer']);
        $this->assertEquals(1, $container['activelySyncGtmDataLayer']);
    }

    public function test_updateContainerVersion_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->updateContainerVersion($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'TheName');
    }

    public function test_updateContainerVersion_shouldFailWhenContainerVersionDoesNotExist()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->api->updateContainerVersion($this->idSite, $this->idContainer, 99999, 'TheName');
    }

    public function test_updateContainerVersion_shouldThrowExceptionForInvalidNameLength()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Version name: The value contains "52" characters but should contain at most 50 characters.');

        $this->setSuperUser();
        $idContainerVersion = $this->api->createContainerVersion($this->idSite, $this->idContainer, 'My Name');
        $this->api->updateContainerVersion($this->idSite, $this->idContainer, $idContainerVersion, 'My Name very long!!!! name should throw an exception', 'TheName');
    }

    public function test_updateContainerVersion_shouldFailWhenWriteUserTargetsLiveReleasedVersion()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_publish_live_container Fake exception');

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        $this->api->updateContainerVersion($this->idSite, $this->idContainer, $this->idLiveContainerVersion, 'Renamed live version');
    }

    public function test_createContainerVersion_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->createContainerVersion($this->idSite, $this->idContainer, 'TheName');
    }

    public function test_createContainerVersion_shouldFailWhenContainerVersionDoesNotExist()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->createContainerVersion($this->idSite, $this->idContainer, 'TheName');
    }

    public function test_createContainerVersion_shouldThrowExceptionForInvalidNameLength()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Version name: The value contains "52" characters but should contain at most 50 characters.');

        $this->setSuperUser();
        $this->api->createContainerVersion($this->idSite, $this->idContainer, 'My Name very long!!!! name should throw an exception');
    }

    public function test_createContainerVersion_shouldFailWhenWriteUserUsesLiveReleasedSourceVersion()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_publish_live_container Fake exception');

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        $this->api->createContainerVersion($this->idSite, $this->idContainer, 'Copy of live version', '', $this->idLiveContainerVersion);
    }

    public function test_deleteContainerVersion_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->deleteContainerVersion($this->idSite, 'foo', $this->idContainerDraftVersion);
    }

    public function test_deleteContainerVersion_shouldFailWhenHavingOnlyWritePermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setAdminUser();
        $this->api->deleteContainerVersion($this->idSite, $this->idContainer, $this->idContainerDraftVersion);
    }

    public function test_createContainer_successEvenWhenDifferentSiteIdAddedInMatomoConfigurationVariable()
    {
        $idSite = 1;
        $newIdSite = Fixture::createWebsite('2012-01-01 02:03:04');
        $idContainer = $this->api->createDefaultContainerForSite($idSite);
        $container = $this->api->getContainer($idSite, $idContainer);
        $idContainerDraftVersion = $container['draft']['idcontainerversion'];
        $variables = $this->api->getContainerVariables($idSite, $idContainer, $idContainerDraftVersion);
        $variable = $variables[0];
        $parameters = $variable['parameters'];
        $parameters['idSite'] = $newIdSite;
        $this->api->updateContainerVariable($idSite, $idContainer, $idContainerDraftVersion, $variable['idvariable'], $variable['name'], $parameters);
        $this->setAdminUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($idSite));
        Site::clearCache(); // so that cache has only the sites admin has access, else was unable to add a test for #990
        $version = $this->api->createContainerVersion($idSite, $idContainer, 'foo', '', $idContainerDraftVersion);
        $this->assertNotEmpty($version);
    }

    public function test_deleteContainerVersion_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('foobar');

        $this->api->deleteContainerVersion($this->idSite, 'foobar', $this->idContainerDraftVersion);
    }

    public function test_deleteContainerVariable_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->deleteContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idVariable = 999);
    }

    public function test_deleteContainerVariable_shouldFailWhenVersionNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->api->deleteContainerVariable($this->idSite, $this->idContainer, 9999, $idVariable = 999);
    }

    public function test_deleteContainerVariable_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "9999" does not exist');
        $this->expectExceptionCode(404);

        $this->api->deleteContainerVariable($this->idSite, 9999, $this->idContainerDraftVersion, $idVariable = 999);
    }

    public function test_deleteContainerVariable_shouldFailWhenMissingCustomTemplateCapability()
    {
        $this->setAdminUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        $idVariable = $this->api->addContainerVariable(
            $this->idSite,
            $this->idContainer,
            $this->idContainerDraftVersion,
            CustomJsFunctionVariable::ID,
            'myCustomVariable'
        );

        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array());
        $this->api->deleteContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idVariable);
    }

    public function test_deleteContainerVariable_shouldFailWhenWriteUserTargetsLiveReleasedVersion()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_publish_live_container Fake exception');

        $this->setWriteUser();
        $this->api->deleteContainerVariable($this->idSite, $this->idContainer, $this->idLiveContainerVersion, 999);
    }

    public function test_deleteContainerTrigger_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->deleteContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idTrigger = 999);
    }

    public function test_deleteContainerTrigger_shouldFailWhenWriteUserTargetsLiveReleasedVersion()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_publish_live_container Fake exception');

        $triggers = $this->api->getContainerTriggers($this->idSite, $this->idContainer, $this->idLiveContainerVersion);

        $this->setWriteUser();
        $this->api->deleteContainerTrigger($this->idSite, $this->idContainer, $this->idLiveContainerVersion, $triggers[0]['idtrigger']);
    }

    public function test_deleteContainerTrigger_shouldFailWhenVersionNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->api->deleteContainerTrigger($this->idSite, $this->idContainer, 9999, $idTrigger = 999);
    }

    public function test_deleteContainerTrigger_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "9999" does not exist');
        $this->expectExceptionCode(404);

        $this->api->deleteContainerTrigger($this->idSite, 9999, $this->idContainerDraftVersion, $idTrigger = 999);
    }

    public function test_deleteContainerTag_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->deleteContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idTag = 999);
    }

    public function test_deleteContainerTag_shouldFailWhenVersionNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->api->deleteContainerTag($this->idSite, $this->idContainer, 9999, $idTag = 999);
    }

    public function test_deleteContainerTag_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "9999" does not exist');
        $this->expectExceptionCode(404);

        $this->api->deleteContainerTag($this->idSite, 9999, $this->idContainerDraftVersion, $idTag = 999);
    }

    public function test_deleteContainerTag_shouldFailWhenMissingCustomTemplateCapability()
    {
        $this->setAdminUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, WindowLoadedTrigger::ID, 'myTagDeleteTrigger');
        $fireTrigger = array($idTrigger);
        $idTag = $this->api->addContainerTag(
            $this->idSite,
            $this->idContainer,
            $this->idContainerDraftVersion,
            CustomHtmlTag::ID,
            'myCustomTag',
            array('customHtml' => 'foo'),
            $fireTrigger
        );

        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array());
        $this->api->deleteContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idTag);
    }

    public function test_pauseContainerTag_shouldFailWhenNotHavingWritePermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->pauseContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idTag = 999);
    }

    public function test_pauseContainerTag_shouldFailWhenVersionNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->api->pauseContainerTag($this->idSite, $this->idContainer, 9999, $idTag = 999);
    }

    public function test_pauseContainerTag_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "9999" does not exist');
        $this->expectExceptionCode(404);

        $this->api->pauseContainerTag($this->idSite, 9999, $this->idContainerDraftVersion, $idTag = 999);
    }

    public function test_pauseContainerTag_shouldFailWhenContainerExistsButTagNotExists()
    {
        $idContainer = $this->api->createDefaultContainerForSite($this->idSite);
        $container = $this->api->getContainer($this->idSite, $idContainer);

        $this->assertFalse($this->api->pauseContainerTag($this->idSite, $idContainer, $container['versions'][0]['idcontainerversion'], $idTag = 999));
    }

    public function test_pauseContainerTag_success()
    {
        $idContainer = $this->api->createDefaultContainerForSite($this->idSite);
        $container = $this->api->getContainer($this->idSite, $idContainer);
        $idContainerDraftVersion = $container['versions'][0]['idcontainerversion'];
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerDraftVersion, WindowLoadedTrigger::ID, 'myNamePauseTagTrigger');
        $fireTrigger = array($idTrigger);
        $idTag = $this->api->addContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, 'CustomImage', 'myName ', array('customImageSrc' => 'foo'), $fireTrigger);

        $this->assertTrue($this->api->pauseContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, $idTag));
        $tag = $this->api->getContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, $idTag);
        $this->assertEquals('paused', $tag['status']);
        $this->assertEquals('myName', $tag['name']);
    }

    public function test_pauseContainerTag_shouldFailWhenMissingCustomTemplateCapability()
    {
        $this->setAdminUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, WindowLoadedTrigger::ID, 'myTagPauseTrigger');
        $fireTrigger = array($idTrigger);
        $idTag = $this->api->addContainerTag(
            $this->idSite,
            $this->idContainer,
            $this->idContainerDraftVersion,
            CustomHtmlTag::ID,
            'myCustomTag',
            array('customHtml' => 'foo'),
            $fireTrigger
        );

        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array());
        $this->api->pauseContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idTag);
    }

    public function test_resumeContainerTag_shouldFailWhenNotHavingWritePermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->resumeContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idTag = 999);
    }

    public function test_resumeContainerTag_shouldFailWhenVersionNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->api->resumeContainerTag($this->idSite, $this->idContainer, 9999, $idTag = 999);
    }

    public function test_resumeContainerTag_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "9999" does not exist');
        $this->expectExceptionCode(404);

        $this->api->resumeContainerTag($this->idSite, 9999, $this->idContainerDraftVersion, $idTag = 999);
    }

    public function test_resumeContainerTag_shouldFailWhenContainerExistsButTagNotExists()
    {
        $idContainer = $this->api->createDefaultContainerForSite($this->idSite);
        $container = $this->api->getContainer($this->idSite, $idContainer);

        $this->assertFalse($this->api->resumeContainerTag($this->idSite, $idContainer, $container['versions'][0]['idcontainerversion'], $idTag = 999));
    }

    public function test_resumeContainerTag_success()
    {
        $idContainer = $this->api->createDefaultContainerForSite($this->idSite);
        $container = $this->api->getContainer($this->idSite, $idContainer);
        $idContainerDraftVersion = $container['versions'][0]['idcontainerversion'];
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerDraftVersion, WindowLoadedTrigger::ID, 'myNamePauseTagTrigger');
        $fireTrigger = array($idTrigger);
        $idTag = $this->api->addContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, 'CustomImage', 'myName ', array('customImageSrc' => 'foo'), $fireTrigger);

        $this->api->pauseContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, $idTag);
        $this->assertTrue($this->api->resumeContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, $idTag));
        $tag = $this->api->getContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, $idTag);
        $this->assertEquals('active', $tag['status']);
        $this->assertEquals('myName', $tag['name']);
    }

    public function test_resumeContainerTag_shouldFailWhenMissingCustomTemplateCapability()
    {
        $this->setAdminUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, WindowLoadedTrigger::ID, 'myTagResumeTrigger');
        $fireTrigger = array($idTrigger);
        $idTag = $this->api->addContainerTag(
            $this->idSite,
            $this->idContainer,
            $this->idContainerDraftVersion,
            CustomHtmlTag::ID,
            'myCustomTag',
            array('customHtml' => 'foo'),
            $fireTrigger
        );
        $this->api->pauseContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idTag);

        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array());
        $this->api->resumeContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idTag);
    }

    public function test_addContainerTagsWithoutStatusShouldReturnActiveWhenNotSet()
    {
        $idContainer = $this->api->createDefaultContainerForSite($this->idSite);
        $container = $this->api->getContainer($this->idSite, $idContainer);
        $idContainerDraftVersion = $container['versions'][0]['idcontainerversion'];
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerDraftVersion, WindowLoadedTrigger::ID, 'myNamePauseTagTrigger');
        $fireTrigger = array($idTrigger);
        $idTag = $this->api->addContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, 'CustomImage', 'myName', array('customImageSrc' => 'foo'), $fireTrigger);
        $tag = $this->api->getContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, $idTag);
        $this->assertEquals('active', $tag['status']);
    }

    public function test_addContainerTagsWithStatusShouldReturnActiveWhenInvalidStatusPassed()
    {
        $idContainer = $this->api->createDefaultContainerForSite($this->idSite);
        $container = $this->api->getContainer($this->idSite, $idContainer);
        $idContainerDraftVersion = $container['versions'][0]['idcontainerversion'];
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerDraftVersion, WindowLoadedTrigger::ID, 'myNamePauseTagTrigger');
        $fireTrigger = array($idTrigger);
        $idTag = $this->api->addContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, 'CustomImage', 'myName', array('customImageSrc' => 'foo'), $fireTrigger, $blockTriggerIds = [], $fireLimit = 'unlimited', $fireDelay = 0, $priority = 999, $startDate = null, $endDate = null, $description = '', $status = 'act');
        $tag = $this->api->getContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, $idTag);
        $this->assertEquals('active', $tag['status']);
    }

    public function test_addContainerTagsWithStatusShouldReturnPausedStatusWhenPassed()
    {
        $idContainer = $this->api->createDefaultContainerForSite($this->idSite);
        $container = $this->api->getContainer($this->idSite, $idContainer);
        $idContainerDraftVersion = $container['versions'][0]['idcontainerversion'];
        $idTrigger = $this->api->addContainerTrigger($this->idSite, $idContainer, $idContainerDraftVersion, WindowLoadedTrigger::ID, 'myNamePauseTagTrigger');
        $fireTrigger = array($idTrigger);
        $idTag = $this->api->addContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, 'CustomImage', 'myName', array('customImageSrc' => 'foo'), $fireTrigger, $blockTriggerIds = [], $fireLimit = 'unlimited', $fireDelay = 0, $priority = 999, $startDate = null, $endDate = null, $description = '', $status = 'paused');
        $tag = $this->api->getContainerTag($this->idSite, $idContainer, $idContainerDraftVersion, $idTag);
        $this->assertEquals('paused', $tag['status']);
    }

    public function test_getContainer_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainer($this->idSite, $this->idContainer);
    }

    public function test_getContainer_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "99999" does not exist');
        $this->expectExceptionCode(404);

        $this->api->getContainer($this->idSite, 99999);
    }

    public function test_getContainer_success()
    {
        $this->setUser();
        $this->assertNotEmpty($this->api->getContainer($this->idSite, $this->idContainer));
    }

    public function test_enablePreviewMode_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->enablePreviewMode($this->idSite, $this->idContainer);
    }

    public function test_enablePreviewMode_shouldFailWhenContainernotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "99999" does not exist');
        $this->expectExceptionCode(404);

        $this->api->enablePreviewMode($this->idSite, 99999);
    }

    public function test_enablePreviewMode_success()
    {
        $this->assertNull($this->api->enablePreviewMode($this->idSite, $this->idContainer));
    }

    public function test_disablePreviewMode_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->disablePreviewMode($this->idSite, $this->idContainer);
    }

    public function test_disablePreviewMode_shouldFailWhenContainernotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "99999" does not exist');
        $this->expectExceptionCode(404);

        $this->api->disablePreviewMode($this->idSite, 99999);
    }

    public function test_changeDebugUrl_shouldChangeDebugUrl()
    {
        $this->assertNull($this->api->changeDebugUrl($this->idSite, 'https://example.org'));
    }

    public function test_changeDebugUrl_shouldChangeDebugUrlShouldFail()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The debug URL is invalid.');
        $this->api->changeDebugUrl($this->idSite, 'example.org');
    }

    public function test_changeDebugUrl_shouldChangeDebugUrlShouldFail2()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The debug URL is invalid.');
        $this->api->changeDebugUrl($this->idSite, 'ssh://example.org');
    }

    public function test_changeDebugUrl_shouldChangeDebugUrlShouldFail3()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The debug URL is invalid.');
        $this->api->changeDebugUrl($this->idSite, 'ssh://httpexample.org');
    }


    public function test_changeDebugUrl_shouldChangeDebugUrlShouldFail4()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The debug URL is invalid.');
        $this->api->changeDebugUrl($this->idSite, 'tel:12345');
    }

    public function test_disablePreviewMode_success()
    {
        $this->assertNull($this->api->disablePreviewMode($this->idSite, $this->idContainer));
    }

    public function test_createDefaultContainerForSite_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->createDefaultContainerForSite($this->idSite);
    }

    public function test_createDefaultContainerForSite_success()
    {
        $this->setSuperUser();
        $idContainer = $this->api->createDefaultContainerForSite($this->idSite);
        $this->assertNotEmpty($idContainer);
    }

    public function test_createDefaultContainerForSite_keepsDraftEditableForWriteUser()
    {
        $this->setSuperUser();
        $idContainer = $this->api->createDefaultContainerForSite($this->idSite);
        $container = $this->api->getContainer($this->idSite, $idContainer);
        $draftVersion = $this->api->getContainerVersion(
            $this->idSite,
            $idContainer,
            $container['draft']['idcontainerversion']
        );

        $this->assertNotEmpty($container['draft']['idcontainerversion']);
        $this->assertSame([], $draftVersion['releases']);

        $versions = $this->api->getContainerVersions($this->idSite, $idContainer);
        $this->assertCount(1, $versions);
        $this->assertSame('0.1.0 - Auto generated', $versions[0]['name']);
        $this->assertCount(1, $versions[0]['releases']);
        $this->assertSame(Environment::ENVIRONMENT_LIVE, $versions[0]['releases'][0]['environment']);

        $this->setWriteUser();
        $triggerId = $this->api->addContainerTrigger(
            $this->idSite,
            $idContainer,
            $container['draft']['idcontainerversion'],
            WindowLoadedTrigger::ID,
            'Write user trigger'
        );

        $idTag = $this->api->addContainerTag(
            $this->idSite,
            $idContainer,
            $container['draft']['idcontainerversion'],
            'CustomImage',
            'Write user tag',
            array('customImageSrc' => 'foo'),
            array($triggerId)
        );

        $this->assertNotEmpty($idTag);
    }

    public function test_addContainerVariable_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'myType', 'myName');
    }

    public function test_addContainerVariable_shouldFailWhenNotHavingCustomTemplatesPermissionsAndCustomTemplateIsUsed()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomJsFunctionVariable::ID, 'myName');
    }

    public function test_updateContainerVariable_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->updateContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 999, 'myName');
    }

    public function test_addContainerTrigger_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->addContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'myType', 'myName');
    }

    public function test_updateContainerTrigger_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->updateContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 999, 'myName');
    }

    public function test_addContainerTag_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->addContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'myType', 'myName');
    }

    public function test_addContainerTag_shouldFailWhenNotHavingCustomTemplatesPermissionsAndCustomTemplateIsUsed()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        $this->api->addContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomHtmlTag::ID, 'myName');
    }

    public function test_addContainerTag_shouldFailForPublishCapabilityWithoutCustomTemplatesCapability()
    {
        // regression: the publish capability must NOT let a user author a new custom template
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));
        $this->api->addContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomHtmlTag::ID, 'myName');
    }

    public function test_addContainerVariable_shouldFailForPublishCapabilityWithoutCustomTemplatesCapability()
    {
        // regression: the publish capability must NOT let a user author a new custom template
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomJsFunctionVariable::ID, 'myName');
    }

    public function test_createContainerVersion_publishCapabilityCanVersionContainerWithCustomTemplate()
    {
        // a publisher without the custom templates capability must still be able to create (and publish) a version
        // of a container that already contains custom templates - the recreation is trusted, already-vetted content
        $idTrigger = $this->test_addContainerTrigger_successRegularTemplateWithWriteUser();

        $this->setAdminUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        $this->api->addContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomHtmlTag::ID, 'myCustomHtml', array('customHtml' => 'foo'), array($idTrigger));

        // switch to a publisher that does NOT hold the custom templates capability
        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));

        $idVersion = $this->api->createContainerVersion($this->idSite, $this->idContainer, 'v with custom html');
        $this->assertNotEmpty($idVersion);

        $version = $this->api->getContainerVersion($this->idSite, $this->idContainer, $idVersion);
        $this->assertSame('v with custom html', $version['name']);

        $this->api->publishContainerVersion($this->idSite, $this->idContainer, $idVersion, Environment::ENVIRONMENT_LIVE);
    }

    /**
     * @dataProvider getCustomTemplateBodies
     */
    public function test_addContainerVariable_needsCustomTemplatesCapabilityForANameACustomTemplateReferences(string $bodyType)
    {
        $this->addCustomTemplateReferencing('ReferencedVar', $bodyType);

        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'ReferencedVar', ['constantValue' => 'x']);
    }

    /**
     * @dataProvider getCustomTemplateBodies
     */
    public function test_updateContainerVariable_needsCustomTemplatesCapabilityToRenameToANameACustomTemplateReferences(string $bodyType)
    {
        $this->addCustomTemplateReferencing('ReferencedVar', $bodyType);
        $this->setWriteUser();
        $idVariable = $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'UnreferencedVar', ['constantValue' => 'x']);

        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->api->updateContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idVariable, 'ReferencedVar', ['constantValue' => 'x']);
    }

    public function test_updateContainerVariable_needsCustomTemplatesCapabilityToRenameAVariableACustomRequestProcessingReferences()
    {
        $this->setSuperUser();
        $idVariable = $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'ReferencedVar', ['constantValue' => 'x']);
        $this->addCustomTemplateReferencing('ReferencedVar', 'CustomRequestProcessing');

        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        $this->api->updateContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idVariable, 'RenamedVar', ['constantValue' => 'x']);
    }

    public function test_addContainerVariable_needsCustomTemplatesCapabilityForANameACustomTemplateReferencesInAnotherCase()
    {
        $this->addCustomTemplateReferencing('ReferencedVar', CustomHtmlTag::ID);

        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'REFERENCEDVAR', ['constantValue' => 'x']);
    }

    /**
     * @dataProvider getReferencesWithWhitespaceInsideTheBraces
     */
    public function test_addContainerVariable_needsCustomTemplatesCapabilityForANameACustomHtmlTagReferencesWithWhitespace(string $reference)
    {
        // a Custom HTML tag trims the text between the braces, so this refers to the variable too
        $this->addCustomTemplateReferencing('ReferencedVar', CustomHtmlTag::ID, $reference);

        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'ReferencedVar', ['constantValue' => 'x']);
    }

    public function getReferencesWithWhitespaceInsideTheBraces(): array
    {
        return [
            'spaces' => ['{{ ReferencedVar }}'],
            'tab and line break' => ["{{\tReferencedVar\n}}"],
        ];
    }

    public function test_addContainerVariable_needsCustomTemplatesCapabilityForANameACustomHtmlTagReferencesAsTheNamesCollationCompares()
    {
        $this->setSuperUser();
        $idVariable = $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'Café', ['constantValue' => 'x']);
        $resolved = StaticContainer::get(VariablesDao::class)->findVariableByName($this->idSite, $this->idContainerDraftVersion, 'Cafe');
        $this->api->deleteContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idVariable);
        if (empty($resolved)) {
            $this->markTestSkipped('The collation of the variable names does not ignore accents');
        }

        // a Custom HTML tag looks the name up with the collation of the names, so this refers to Café too
        $this->addCustomTemplateReferencing('Cafe', CustomHtmlTag::ID);

        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'Café', ['constantValue' => 'x']);
    }

    public function test_addContainerVariable_allowsANameNoCustomTemplateReferencesWithoutCustomTemplatesCapability()
    {
        $this->addCustomTemplateReferencing('ReferencedVar', CustomJsFunctionVariable::ID);

        $this->setWriteUser();
        $idVariable = $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'UnreferencedVar', ['constantValue' => 'x']);
        $this->assertNotEmpty($idVariable);
    }

    /**
     * @dataProvider getUsersAllowedToUseCustomTemplates
     */
    public function test_addContainerVariable_allowsANameACustomTemplateReferencesWithCustomTemplatesCapability(string $setUser)
    {
        $this->addCustomTemplateReferencing('ReferencedVar', CustomJsFunctionVariable::ID);

        $this->$setUser();
        if ($setUser !== 'setSuperUser') {
            FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        }
        $idVariable = $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'ReferencedVar', ['constantValue' => 'x']);
        $this->assertNotEmpty($idVariable);
    }

    public function getUsersAllowedToUseCustomTemplates(): array
    {
        return [
            'write user with the capability' => ['setWriteUser'],
            'admin with the capability' => ['setAdminUser'],
            'super user' => ['setSuperUser'],
        ];
    }

    /**
     * @dataProvider getUsersWithoutWriteAccess
     */
    public function test_addContainerVariable_refusesANameACustomTemplateReferencesWithoutWriteAccess(string $setUser)
    {
        $this->addCustomTemplateReferencing('ReferencedVar', CustomJsFunctionVariable::ID);

        $this->expectException(\Piwik\NoAccessException::class);

        $this->$setUser();
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'ReferencedVar', ['constantValue' => 'x']);
    }

    public function getUsersWithoutWriteAccess(): array
    {
        return [
            'anonymous' => ['setAnonymousUser'],
            'view user' => ['setUser'],
            'write user of another site' => ['setWriteUserOfAnotherSite'],
        ];
    }

    public function test_createContainerVersion_keepsAVariableACustomTemplateReferencesWithoutCustomTemplatesCapability()
    {
        $this->addCustomTemplateReferencing('ReferencedVar', CustomJsFunctionVariable::ID);
        $this->setSuperUser();
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Constant', 'ReferencedVar', ['constantValue' => 'x']);

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));
        $idVersion = $this->api->createContainerVersion($this->idSite, $this->idContainer, 'v with referenced variable');

        $names = array_column($this->api->getContainerVariables($this->idSite, $this->idContainer, $idVersion), 'name');
        $this->assertContains('ReferencedVar', $names);
    }

    public function getCustomTemplateBodies(): array
    {
        return [
            'custom JS function' => [CustomJsFunctionVariable::ID],
            'custom request processing' => ['CustomRequestProcessing'],
            'custom HTML' => [CustomHtmlTag::ID],
        ];
    }

    /**
     * Adds, as super user, a custom template of the given type whose body references {{$variableName}}
     */
    private function addCustomTemplateReferencing(string $variableName, string $bodyType, ?string $reference = null): void
    {
        $this->setSuperUser();
        $reference = $reference ?? '{{' . $variableName . '}}';
        if ($bodyType === CustomHtmlTag::ID) {
            $idTrigger = $this->api->addContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, WindowLoadedTrigger::ID, 'ReferencingTrigger');
            $this->api->addContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomHtmlTag::ID, 'ReferencingTag', ['customHtml' => '<p>' . $reference . '</p>'], [$idTrigger]);
            return;
        }

        $functionStart = $bodyType === CustomJsFunctionVariable::ID ? 'function () {' : 'function(request){';
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $bodyType, 'ReferencingVariable', ['jsFunction' => $functionStart . ' return ' . $reference . '; }']);
    }

    protected function setWriteUserOfAnotherSite()
    {
        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesView = array();
        FakeAccess::$idSitesWrite = array(1, 3);
        FakeAccess::$idSitesAdmin = array();
    }

    public function test_updateContainerTag_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->api->updateContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 999, 'myName ');
        $tag = $this->api->getContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 999);
        $this->assertEquals('myName', $tag['myName']);
    }


    public function test_exportContainerVersion_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->exportContainerVersion($this->idSite, $this->idContainer);
    }

    public function test_exportContainerVersion_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "99999" does not exist');
        $this->expectExceptionCode(404);

        $this->api->exportContainerVersion($this->idSite, 99999);
    }

    public function test_exportContainerVersion_success()
    {
        $this->setUser();
        $this->assertNotEmpty($this->api->exportContainerVersion($this->idSite, $this->idContainer));
    }

    public function test_exportContainerQuoteVersion_success()
    {
        $this->setUser();
        $container = $this->api->exportContainerVersion($this->idSite, $this->idContainerQuotes);
        $this->assertNotEmpty($container);

        $tags = $container['tags'];
        $pausedCount = 0;
        $invalidCount = 0;
        $activeCount = 0;
        foreach ($tags as $tag) {
            if ($tag['status'] === TagsDao::STATUS_ACTIVE) {
                $activeCount++;
            } elseif ($tag['status'] === TagsDao::STATUS_PAUSED) {
                $pausedCount++;
            } else {
                $invalidCount++;
            }
        }

        $this->assertSame(0, $invalidCount);
        $this->assertSame(1, $activeCount);
        $this->assertSame(2, $pausedCount);
    }

    public function test_importContainerVersion_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $export = $this->getValidImportJson();
        $this->setUser();
        $this->api->importContainerVersion($export, $this->idSite, $this->idContainer);
    }

    public function test_importContainerVersion_shouldFailWhenContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "99999" does not exist');
        $this->expectExceptionCode(404);

        $export = $this->getValidImportJson();
        $this->api->importContainerVersion($export, $this->idSite, 99999);
    }

    public function test_importContainerVersion_shouldFailWhenJsonIsInvalid()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Invalid format for exportedContainerVersion. Value needs to be a valid JSON');
        $this->expectExceptionCode(400);

        $this->api->importContainerVersion('{"fo:2"L_"', $this->idSite, $this->idContainer);
    }

    public function test_importContainerVersion_whenImportIsNotAnArray()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Invalid format for exportedContainerVersion. Value needs to be a valid JSON');
        $this->expectExceptionCode(400);

        $this->api->importContainerVersion('""', $this->idSite, $this->idContainer);
    }

    public function test_importContainerVersion_shouldFailWhenExistingDraftHasCustomTemplateTagAndUserHasNoCustomTemplatesCapability()
    {
        // regression: the publish capability must NOT let a user delete an existing custom template by importing
        // a container version that simply omits it. The draft of container1 holds a CustomHtml tag
        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));

        try {
            $this->api->importContainerVersion($this->getEmptyImportJson(), $this->idSite, $this->idContainer);
            $this->fail('An expected exception has not been raised');
        } catch (\Piwik\NoAccessException $e) {
            $this->assertStringContainsString('tagmanager_use_custom_templates', $e->getMessage());
        }

        $this->setSuperUser();
        $tagNames = array_column($this->api->getContainerTags($this->idSite, $this->idContainer, $this->idContainerDraftVersion), 'name');
        $this->assertContains('My Tag 2', $tagNames);
    }

    public function test_importContainerVersion_shouldFailWhenExistingDraftHasCustomTemplateVariableAndUserHasNoCustomTemplatesCapability()
    {
        // container3 has an otherwise empty draft, so the custom template variable is what has to be detected here.
        // The draft of container1 could not show this as its CustomHtml tag is detected before any variable is looked at
        $idVariable = $this->api->addContainerVariable($this->idSite, $this->idContainerDraftOnly, $this->tagFixture->idContainer3DraftVersion, CustomJsFunctionVariable::ID, 'myCustomJs', array('jsFunction' => 'function () { return 1; }'));

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));

        try {
            $this->api->importContainerVersion($this->getEmptyImportJson(), $this->idSite, $this->idContainerDraftOnly);
            $this->fail('An expected exception has not been raised');
        } catch (\Piwik\NoAccessException $e) {
            $this->assertStringContainsString('tagmanager_use_custom_templates', $e->getMessage());
        }

        // the rejected import must not have modified the draft at all, so the variable still has its original ID
        $this->setSuperUser();
        $variable = $this->api->getContainerVariable($this->idSite, $this->idContainerDraftOnly, $this->tagFixture->idContainer3DraftVersion, $idVariable);
        $this->assertSame('myCustomJs', $variable['name']);
    }

    public function test_importContainerVersion_shouldNotCreateBackupVersionWhenNotAllowedToReplaceCustomTemplate()
    {
        $this->api->addContainerVariable($this->idSite, $this->idContainerDraftOnly, $this->tagFixture->idContainer3DraftVersion, CustomJsFunctionVariable::ID, 'myCustomJs', array('jsFunction' => 'function () { return 1; }'));

        $versionsBefore = count($this->api->getContainerVersions($this->idSite, $this->idContainerDraftOnly));

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));

        try {
            $this->api->importContainerVersion($this->getEmptyImportJson(), $this->idSite, $this->idContainerDraftOnly, 'myBackup');
            $this->fail('An expected exception has not been raised');
        } catch (\Piwik\NoAccessException $e) {
            $this->assertStringContainsString('tagmanager_use_custom_templates', $e->getMessage());
        }

        // the check happens before the backup version is created, so no leftover backup must exist
        $this->setSuperUser();
        $this->assertCount($versionsBefore, $this->api->getContainerVersions($this->idSite, $this->idContainerDraftOnly));
    }

    public function test_importContainerVersion_successForPublisherWhenNoCustomTemplatesInvolved()
    {
        // a publisher without the custom templates capability must still be able to import into a draft that holds
        // no custom templates
        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));

        $import = json_encode(array(
            'context' => WebContext::ID,
            'tags' => array(),
            'triggers' => array(),
            'variables' => array(
                array(
                    'type' => 'Constant',
                    'name' => 'myConstant',
                    'description' => '',
                    'default_value' => '',
                    'lookup_table' => array(),
                    'parameters' => array('constantValue' => 'test'),
                ),
            ),
        ));

        $this->api->importContainerVersion($import, $this->idSite, $this->idContainerDraftOnly);

        $this->setSuperUser();
        $names = array_column($this->api->getContainerVariables($this->idSite, $this->idContainerDraftOnly, $this->tagFixture->idContainer3DraftVersion), 'name');
        $this->assertContains('myConstant', $names);
    }

    public function test_importContainerVersion_canReplaceExistingCustomTemplateWithCustomTemplatesCapability()
    {
        $idVariable = $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomJsFunctionVariable::ID, 'myCustomJs2', array('jsFunction' => 'function () { return 1; }'));

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));

        $this->api->importContainerVersion($this->getEmptyImportJson(), $this->idSite, $this->idContainer);

        $this->setSuperUser();
        $this->assertFalse($this->api->getContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $idVariable));
    }

    public function test_importContainerVersionShouldRollBackToOlderDraftWhenExportDraftHasErrors()
    {
        $currentDraftVersion = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $isException = false;
        $newContainerDetails = [
            'context' => 'web',
            'tags' => [
                $currentDraftVersion['tags'][0]
            ],
            'triggers' => [
                $currentDraftVersion['triggers'][0]
            ],
            'variables' => [
                [
                    'type' => 'Constant',
                    'name' => 'Constant-Reference', // Note the extra space
                    'description' => '',
                    'default_value' => '',
                    'lookup_table' => [],
                    'parameters' => ['constantValue' => 'test'],
                ],
                [
                    'type' => 'CustomJsFunction',
                    'name' => 'Custom JavaScript Constant Ref',
                    'description' => '',
                    'default_value' => '',
                    'lookup_table' => [],
                    'parameters' => ['jsFunction' => 'function () { return "{{Constant-Reference}}"; }'],
                ]
            ],
        ];
        $newContainerDetails['triggers'][0]['conditions'][] = ['comparison' => 'equals', 'actual' => 'Constant-Reference ', 'expected' => false];
        try {
            $this->api->importContainerVersion(json_encode($newContainerDetails), $this->idSite, $this->idContainer);
        } catch (\Exception $e) {
            $isException = true;
        }

        $this->assertTrue($isException);
        $rollBackedDraftVersion = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $this->assertNotEmpty($rollBackedDraftVersion['tags']);
        $this->assertNotEmpty($rollBackedDraftVersion['triggers']);
        $this->assertNotEmpty($rollBackedDraftVersion['variables']);
        $this->assertEquals($rollBackedDraftVersion['tags'][1]['name'], $currentDraftVersion['tags'][1]['name']);
        $this->assertEquals($rollBackedDraftVersion['triggers'][1]['name'], $currentDraftVersion['triggers'][1]['name']);
        $this->assertEquals($rollBackedDraftVersion['variables'][1]['name'], $currentDraftVersion['variables'][1]['name']);
    }

    public function test_importContainerVersion_failsWithoutChangingDraftWhenNamesAreUsedMoreThanOnce()
    {
        $draftBefore = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $import = $draftBefore;
        $import['tags'][] = $import['tags'][0];

        try {
            $this->api->importContainerVersion(json_encode($import), $this->idSite, $this->idContainer);
            $this->fail('An expected exception has not been raised');
        } catch (\Exception $e) {
            $this->assertStringStartsWith('Some names are used more than once in the imported file.', $e->getMessage());
            $this->assertStringEndsWith(': Tag "' . $import['tags'][0]['name'] . '".', $e->getMessage());
        }

        $this->assertSame($draftBefore, $this->api->exportContainerVersion($this->idSite, $this->idContainer));
    }

    public function test_importContainerVersion_failsBeforeReplacingDraftWhenNamesOnlyDifferInSurroundingSpaces()
    {
        // names are trimmed when they are saved, so these two would end up with the same name
        $draftBefore = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $versionsBefore = $this->api->getContainerVersions($this->idSite, $this->idContainer);
        $import = $draftBefore;
        $import['tags'][] = array_merge($import['tags'][0], ['name' => ' ' . $import['tags'][0]['name'] . ' ']);

        try {
            $this->api->importContainerVersion(json_encode($import), $this->idSite, $this->idContainer, 'myBackup');
            $this->fail('An expected exception has not been raised');
        } catch (\Exception $e) {
            $this->assertStringStartsWith('Some names are used more than once in the imported file.', $e->getMessage());
            $this->assertStringEndsWith(': Tag "' . $import['tags'][0]['name'] . '".', $e->getMessage());
        }

        $this->assertSame($versionsBefore, $this->api->getContainerVersions($this->idSite, $this->idContainer));
        $this->assertSame($draftBefore, $this->api->exportContainerVersion($this->idSite, $this->idContainer));
    }

    public function test_importContainerVersion_checksNamesEvenWhenCalledAsDraftRestore()
    {
        // the parameter can be set by any API caller, so it must not skip the check
        $draftBefore = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $import = $draftBefore;
        $import['tags'][] = $import['tags'][0];

        try {
            $this->api->importContainerVersion(json_encode($import), $this->idSite, $this->idContainer, '', true);
            $this->fail('An expected exception has not been raised');
        } catch (\Exception $e) {
            $this->assertStringStartsWith('Some names are used more than once in the imported file.', $e->getMessage());
        }

        $this->assertSame($draftBefore, $this->api->exportContainerVersion($this->idSite, $this->idContainer));
    }

    public function test_importContainerVersion_explainsThatNamesAreUsedMoreThanOnceInDraftWhenBackupFails()
    {
        $draft = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $this->makeDraftNameUsedTwice('tagmanager_tag', 'idtag', $draft['tags']);
        $draftBefore = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $versionsBefore = $this->api->getContainerVersions($this->idSite, $this->idContainer);

        try {
            $this->api->importContainerVersion($this->getEmptyImportJson(), $this->idSite, $this->idContainer, 'myBackup');
            $this->fail('An expected exception has not been raised');
        } catch (\Exception $e) {
            $this->assertStringStartsWith('Some names are used more than once in the draft.', $e->getMessage());
            $this->assertStringEndsWith(': Tag "' . $draft['tags'][0]['name'] . '".', $e->getMessage());
        }

        $this->assertSame($versionsBefore, $this->api->getContainerVersions($this->idSite, $this->idContainer));
        $this->assertSame($draftBefore, $this->api->exportContainerVersion($this->idSite, $this->idContainer));
    }

    public function test_importContainerVersion_restoresWholeDraftWithDuplicateTagNamesWhenImportFails()
    {
        $draft = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $duplicateName = $this->makeDraftNameUsedTwice('tagmanager_tag', 'idtag', $draft['tags'], 'Tag & <b>"Ä"</b>');
        $draftBefore = $this->api->exportContainerVersion($this->idSite, $this->idContainer);

        try {
            $this->api->importContainerVersion($this->getImportJsonFailingAfterDraftIsEmptied(), $this->idSite, $this->idContainer);
            $this->fail('An expected exception has not been raised');
        } catch (\Exception $e) {
            $this->assertStringStartsWith('Fire Trigger: A value needs to be provided.', $e->getMessage());
            $this->assertStringEndsWith('The previous draft was restored, but some of its names were used more than once, so these items now have a new name: Tag "' . $duplicateName . ' (1)".', $e->getMessage());
        }

        $draftAfter = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $this->assertSameNames($draftBefore['variables'], $draftAfter['variables']);
        $this->assertSameNames($draftBefore['triggers'], $draftAfter['triggers']);
        $this->assertSameNames($draftBefore['tags'], $draftAfter['tags'], $duplicateName);
    }

    public function test_importContainerVersion_restoresWholeDraftWithDuplicateVariableNamesWhenImportFails()
    {
        // variables are restored first, so before, everything after the duplicate variable got lost
        $draft = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $duplicateName = $this->makeDraftNameUsedTwice('tagmanager_variable', 'idvariable', $draft['variables']);
        $draftBefore = $this->api->exportContainerVersion($this->idSite, $this->idContainer);

        try {
            $this->api->importContainerVersion($this->getImportJsonFailingAfterDraftIsEmptied(), $this->idSite, $this->idContainer);
            $this->fail('An expected exception has not been raised');
        } catch (\Exception $e) {
            $this->assertStringEndsWith('these items now have a new name: Variable "' . $duplicateName . ' (1)".', $e->getMessage());
        }

        $draftAfter = $this->api->exportContainerVersion($this->idSite, $this->idContainer);
        $this->assertSameNames($draftBefore['variables'], $draftAfter['variables'], $duplicateName);
        $this->assertSameNames($draftBefore['triggers'], $draftAfter['triggers']);
        $this->assertSameNames($draftBefore['tags'], $draftAfter['tags']);
    }

    /**
     * A draft can contain names used more than once, eg after restoring an older version, even though the API does
     * not allow adding them. Gives the second entity the name of the first one.
     */
    private function makeDraftNameUsedTwice(string $table, string $idColumn, array $entities, ?string $name = null): string
    {
        $this->assertGreaterThanOrEqual(2, count($entities));
        $name = $name ?? $entities[0]['name'];
        foreach ([$entities[0][$idColumn], $entities[1][$idColumn]] as $id) {
            Db::query('UPDATE ' . Common::prefixTable($table) . ' SET `name` = ? WHERE ' . $idColumn . ' = ?', [$name, $id]);
        }

        return $name;
    }

    /**
     * Compares the names, where the second use of the given duplicate name is expected to have got a number added
     */
    private function assertSameNames(array $before, array $after, ?string $duplicateName = null): void
    {
        $expected = array_column($before, 'name');
        if ($duplicateName !== null) {
            $expected[array_keys($expected, $duplicateName, true)[1]] = $duplicateName . ' (1)';
        }
        $actual = array_column($after, 'name');
        sort($expected);
        sort($actual);

        $this->assertSame($expected, $actual);
    }

    /**
     * The draft is emptied before the import starts, and the import then fails on the tag without a fire trigger
     */
    private function getImportJsonFailingAfterDraftIsEmptied(): string
    {
        return json_encode([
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
    }

    private function getValidImportJson()
    {
        return json_encode($this->api->exportContainerVersion($this->idSite, $this->idContainer));
    }

    private function getEmptyImportJson()
    {
        return json_encode(array(
            'context' => WebContext::ID,
            'tags' => array(),
            'triggers' => array(),
            'variables' => array(),
        ));
    }

    public function test_getContainerInstallInstructions_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerInstallInstructions($this->idSite, $this->idContainer, Environment::ENVIRONMENT_LIVE);
    }

    public function test_getContainerInstallInstructionsReact_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerInstallInstructions($this->idSite, $this->idContainer, Environment::ENVIRONMENT_LIVE, 'react');
    }

    public function test_getContainerInstallInstructions_containerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "foo01bar" does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getContainerInstallInstructions($this->idSite, 'foo01bar', Environment::ENVIRONMENT_LIVE);
    }

    public function test_getContainerInstallInstructionsReact_containerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "foo01bar" does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getContainerInstallInstructions($this->idSite, 'foo01bar', Environment::ENVIRONMENT_LIVE, 'react');
    }

    public function test_getContainerInstallInstructions_success()
    {
        $this->setUser();
        $this->assertNotEmpty(
            $this->api->getContainerInstallInstructions($this->idSite, $this->idContainer, Environment::ENVIRONMENT_LIVE)
        );

        $this->assertNotEmpty(
            $this->api->getContainerInstallInstructions($this->idSite, $this->idContainer, Environment::ENVIRONMENT_LIVE, 'react')
        );
    }

    public function test_getContainerEmbedCode_shouldFailWhenNotHavingViewPermissions()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerEmbedCode($this->idSite, $this->idContainer, Environment::ENVIRONMENT_LIVE);
    }

    public function test_getContainerEmbedCode_containerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "foo01bar" does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getContainerEmbedCode($this->idSite, 'foo01bar', Environment::ENVIRONMENT_LIVE);
    }

    public function test_getContainerEmbedCode_success()
    {
        $this->setUser();
        $this->assertNotEmpty(
            $this->api->getContainerEmbedCode($this->idSite, $this->idContainer, Environment::ENVIRONMENT_LIVE)
        );
    }

    public function test_getContainerTags_whenNotHavingAccess()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerTags($this->idSite, $this->idContainer, $this->idContainerDraftVersion);
    }

    public function test_getContainerTags_ContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "9999" does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getContainerTags($this->idSite, 9999, $this->idContainerDraftVersion);
    }

    public function test_getContainerTags_idContainerVersionNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getContainerTags($this->idSite, $this->idContainer, 99999);
    }

    public function test_getContainerTags_success()
    {
        $this->setUser();
        $this->assertNotEmpty(
            $this->api->getContainerTags($this->idSite, $this->idContainer, $this->idContainerDraftVersion)
        );
    }

    public function test_getContainerTriggers_whenNotHavingAccess()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerTriggers($this->idSite, $this->idContainer, $this->idContainerDraftVersion);
    }

    public function test_getContainerTriggers_ContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "9999" does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getContainerTriggers($this->idSite, 9999, $this->idContainerDraftVersion);
    }

    public function test_getContainerTriggers_idContainerVersionNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getContainerTriggers($this->idSite, $this->idContainer, 99999);
    }

    public function test_getContainerTriggers_success()
    {
        $this->setUser();
        $this->assertNotEmpty(
            $this->api->getContainerTriggers($this->idSite, $this->idContainer, $this->idContainerDraftVersion)
        );
    }

    public function test_getContainerTriggerReferences_UserHasNoAccess()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerTriggerReferences($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 999);
    }

    public function test_getContainerVariableReferences_UserHasNoAccess()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerVariableReferences($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 999);
    }

    public function test_getContainerVariables_UserHasNoAccess()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getContainerVariables($this->idSite, $this->idContainer, $this->idContainerDraftVersion);
    }

    public function test_getContainerVariables_ContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "9999" does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getContainerVariables($this->idSite, 9999, $this->idContainerDraftVersion);
    }

    public function test_getContainerVariables_idContainerVersionNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getContainerVariables($this->idSite, $this->idContainer, 99999);
    }

    public function test_getContainerVariables_success()
    {
        $this->setUser();
        $this->assertNotEmpty(
            $this->api->getContainerVariables($this->idSite, $this->idContainer, $this->idContainerDraftVersion)
        );
    }

    public function test_getAvailableContainerVariables_UserHasNoAccess()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasViewAccess');

        $this->setAnonymousUser();
        $this->api->getAvailableContainerVariables($this->idSite, $this->idContainer, $this->idContainerDraftVersion);
    }

    public function test_getAvailableContainerVariables_ContainerNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container "9999" does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getAvailableContainerVariables($this->idSite, 9999, $this->idContainerDraftVersion);
    }

    public function test_getAvailableContainerVariables_idContainerVersionNotExists()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The requested container version does not exist');
        $this->expectExceptionCode(404);

        $this->setUser();
        $this->api->getAvailableContainerVariables($this->idSite, $this->idContainer, 99999);
    }

    public function test_getAvailableContainerVariables_success()
    {
        $this->setUser();
        $this->assertNotEmpty(
            $this->api->getAvailableContainerVariables($this->idSite, $this->idContainer, $this->idContainerDraftVersion)
        );
    }

    public function setUp(): void
    {
        parent::setUp();

        $this->tagFixture = new TagManagerFixture();
        $this->tagFixture->setUpWebsite();
        $this->tagFixture->setUpContainers();

        // we do not want to use idSite = 1, instead as we will sometimes also have idTag = 1... better tests this way
        $this->idSite = $this->tagFixture->idSite2;
        $this->idContainer = $this->tagFixture->idContainer1;
        $this->idContainerQuotes = $this->tagFixture->idContainerQuotes;
        $this->idContainerDraftOnly = $this->tagFixture->idContainer3;
        $this->idContainerDraftVersion = $this->tagFixture->idContainer1DraftVersion;
        $this->idLiveContainerVersion = $this->tagFixture->idContainer1Version4;

        $this->api = API::getInstance();

        $this->setSuperUser();
    }

    public function test_addContainerTrigger_successRegularTemplateWithWriteUser($name = 'myName')
    {
        $this->setWriteUser();
        $id = $this->api->addContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, WindowLoadedTrigger::ID, $name);
        $this->assertNotEmpty($id);
        return $id;
    }

    public function test_addContainerTrigger_failsForAConditionActualThatIsNotAScalar()
    {
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage(Piwik::translate('TagManager_ErrorArrayMissingValue', ['actual', Piwik::translate('TagManager_Conditions'), 0]));

        $this->api->addContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, WindowLoadedTrigger::ID, 'myName', [], [
            ['actual' => ['PageUrl'], 'comparison' => 'equals', 'expected' => '1'],
        ]);
    }

    public function test_updateContainerTrigger_failsForABooleanConditionActual()
    {
        $id = $this->api->addContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, WindowLoadedTrigger::ID, 'myName');

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage(Piwik::translate('TagManager_ErrorArrayMissingValue', ['actual', Piwik::translate('TagManager_Conditions'), 0]));

        $this->api->updateContainerTrigger($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $id, 'myName', [], [
            ['actual' => true, 'comparison' => 'equals', 'expected' => '1'],
        ]);
    }

    public function test_addContainerVariable_successRegularTemplateWithWriteUser()
    {
        $this->setWriteUser();
        $id = $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'Url', 'myName ');
        $this->assertNotEmpty($id);
        return $id;
    }

    public function test_updateContainerVariable_successRegularTemplateWithWriteUser()
    {
        $id = $this->test_addContainerVariable_successRegularTemplateWithWriteUser();
        $variable = $this->api->getContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $id);
        $this->assertEquals('myName', $variable['name']);

        $this->api->updateContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $id, 'myName2 ', array('urlPart' => 'href'));

        $variable = $this->api->getContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $id);
        $this->assertEquals('myName2', $variable['name']);
    }

    public function test_updateContainerVariable_failMissingCustomTemplatePermission()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');
        $this->setWriteUser();
        $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomJsFunctionVariable::ID, 'myName');
    }

    public function test_updateContainerVariable_successWithCustomTemplatePermission()
    {
        // This test case actually doesn't have any assertions, but the fixture already performs some when it is set up.
        // self::expectNotToPerformAssertions();

        $this->setAdminUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        $id = $this->api->addContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomJsFunctionVariable::ID, 'myName');

        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));

        $this->api->updateContainerVariable($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $id, 'myName2');
    }

    public function test_addContainerTag_successRegularTemplateWithWriteUser()
    {
        $idTrigger = $this->test_addContainerTrigger_successRegularTemplateWithWriteUser();
        $this->setWriteUser();
        $fireTrigger = array($idTrigger);
        $id = $this->api->addContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, 'CustomImage', 'myName', array('customImageSrc' => 'foo'), $fireTrigger);
        $this->assertNotEmpty($id);
        return $id;
    }

    public function test_updateContainerTag_successRegularTemplateWithWriteUser()
    {
        $id = $this->test_addContainerTag_successRegularTemplateWithWriteUser();

        $this->setWriteUser();

        $idTrigger = $this->test_addContainerTrigger_successRegularTemplateWithWriteUser($name = 'foobar');
        $fireTrigger = array($idTrigger);
        $this->api->updateContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $id, 'myName2', array('customImageSrc' => 'foo'), $fireTrigger);
    }

    public function test_updateContainerTag_failMissingCustomTemplatePermission()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');
        $idTrigger = $this->test_addContainerTrigger_successRegularTemplateWithWriteUser($name = 'foobar');
        $this->setAdminUser();

        $fireTrigger = array($idTrigger);

        $this->api->addContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomHtmlTag::ID, 'myName', array('customHtml' => 'foo'), $fireTrigger);
    }

    public function test_updateContainerTag_successWithCustomTemplatePermission()
    {
        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        $idTrigger = $this->test_addContainerTrigger_successRegularTemplateWithWriteUser();

        $fireTrigger = array($idTrigger);
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));
        $id = $this->api->addContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, CustomHtmlTag::ID, 'myName', array('customHtml' => 'foo'), $fireTrigger);

        $this->api->updateContainerTag($this->idSite, $this->idContainer, $this->idContainerDraftVersion, $id, 'myName2', array('customHtml' => 'foo'), $fireTrigger);
    }

    public function test_deleteContainerTag_shouldFailWhenWriteUserTargetsLiveReleasedVersion()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_publish_live_container Fake exception');

        $tags = $this->api->getContainerTags($this->idSite, $this->idContainer, $this->idLiveContainerVersion);

        $this->setWriteUser();
        $this->api->deleteContainerTag($this->idSite, $this->idContainer, $this->idLiveContainerVersion, $tags[0]['idtag']);
    }

    public function test_addContainerTrigger_shouldFailWhenWriteUserTargetsVersionReleasedToStaging()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWriteUser();
        $this->api->addContainerTrigger($this->idSite, $this->idContainer, $this->tagFixture->idContainer1Version5, WindowLoadedTrigger::ID, 'myName');
    }

    public function test_deleteContainerTag_shouldFailWhenWriteUserTargetsUnreleasedVersion()
    {
        $this->expectException(\Piwik\NoAccessException::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $tags = $this->api->getContainerTags($this->idSite, $this->idContainer, $this->tagFixture->idContainer1Version3);

        $this->setWriteUser();
        $this->api->deleteContainerTag($this->idSite, $this->idContainer, $this->tagFixture->idContainer1Version3, $tags[0]['idtag']);
    }

    public function test_addContainerTrigger_shouldSucceedWhenWriteUserWithCustomTemplatesCapabilityTargetsVersionReleasedToStaging()
    {
        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->idSite));

        $id = $this->api->addContainerTrigger($this->idSite, $this->idContainer, $this->tagFixture->idContainer1Version5, WindowLoadedTrigger::ID, 'myName');

        $this->assertNotEmpty($this->api->getContainerTrigger($this->idSite, $this->idContainer, $this->tagFixture->idContainer1Version5, $id));
    }

    public function test_enablePreviewMode_shouldAllowWriteUserForLiveReleasedVersion()
    {
        $this->setWriteUser();
        $this->api->enablePreviewMode($this->idSite, $this->idContainer, $this->idLiveContainerVersion);

        $container = $this->api->getContainer($this->idSite, $this->idContainer);
        $this->assertNotEmpty($container['releases']);
    }

    public function test_updateContainerVersion_shouldSucceedWhenWriteUserHasPublishLiveCapability()
    {
        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(
            UseCustomTemplates::ID => array($this->idSite),
            PublishLiveContainer::ID => array($this->idSite),
        );

        $this->api->updateContainerVersion($this->idSite, $this->idContainer, $this->idLiveContainerVersion, 'renamed by publish live');
        $version = $this->api->getContainerVersion($this->idSite, $this->idContainer, $this->idLiveContainerVersion);

        $this->assertSame('renamed by publish live', $version['name']);
    }

    public function test_createContainerVersion_recordsCreatorShownOnlyToUsersWithWriteAccess()
    {
        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));
        $idVersion = $this->api->createContainerVersion($this->idSite, $this->idContainer, 'version with creator');

        $this->assertSame(array_fill(0, 4, 'testUser'), $this->getVersionCreatorSeenThroughApi($idVersion));

        $this->setUser();
        $this->assertSame(array_fill(0, 4, null), $this->getVersionCreatorSeenThroughApi($idVersion));
    }

    public function test_deletingUser_anonymisesTheirVersionsAndReleases()
    {
        $this->setWriteUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->idSite));
        $idVersion = $this->api->createContainerVersion($this->idSite, $this->idContainer, 'version to anonymise');
        $this->api->publishContainerVersion($this->idSite, $this->idContainer, $idVersion, Environment::ENVIRONMENT_LIVE);

        $this->setSuperUser();
        Piwik::postEvent('UsersManager.deleteUser', ['testUser']);

        $version = $this->api->getContainerVersion($this->idSite, $this->idContainer, $idVersion);
        $this->assertNull($version['created_by']);
        $this->assertSame([''], array_column($version['releases'], 'release_login'));
    }

    /**
     * @return array the version's created_by as returned by getContainerVersion, getContainerVersions, getContainer
     *               and getContainers
     */
    private function getVersionCreatorSeenThroughApi($idVersion): array
    {
        $findCreator = function (array $versions) use ($idVersion) {
            $creators = array_column($versions, 'created_by', 'idcontainerversion');
            $this->assertArrayHasKey($idVersion, $creators);
            return $creators[$idVersion];
        };
        $containers = array_column($this->api->getContainers($this->idSite), null, 'idcontainer');

        return [
            $this->api->getContainerVersion($this->idSite, $this->idContainer, $idVersion)['created_by'],
            $findCreator($this->api->getContainerVersions($this->idSite, $this->idContainer)),
            $findCreator($this->api->getContainer($this->idSite, $this->idContainer)['versions']),
            $findCreator($containers[$this->idContainer]['versions']),
        ];
    }

    protected function setSuperUser()
    {
        FakeAccess::clearAccess(true);
    }

    protected function setAnonymousUser()
    {
        FakeAccess::clearAccess();
        FakeAccess::$identity = 'anonymous';
    }

    protected function setUser()
    {
        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesView = array(1,3, $this->idSite);
        FakeAccess::$idSitesAdmin = array();
    }

    protected function setWriteUser()
    {
        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesView = array();
        FakeAccess::$idSitesWrite = array(1,3, $this->idSite);
        FakeAccess::$idSitesAdmin = array();
    }

    protected function setAdminUser()
    {
        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesView = array();
        FakeAccess::$idSitesAdmin = array(1,3, $this->idSite);
    }

    public function provideContainerConfig()
    {
        return array(
            'Piwik\Access' => new FakeAccessTagManager()
        );
    }
}
