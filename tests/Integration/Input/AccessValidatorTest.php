<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration\Input;

use Piwik\Exception\NoPrivilegesException;
use Piwik\Exception\ThingNotFoundException;
use Piwik\NoAccessException;
use Piwik\Plugins\TagManager\Access\Capability\PublishLiveContainer;
use Piwik\Plugins\TagManager\Access\Capability\TagManagerWrite;
use Piwik\Plugins\TagManager\Access\Capability\UseCustomTemplates;
use Piwik\Plugins\TagManager\Dao\ContainerVersionsDao;
use Piwik\Plugins\TagManager\Input\AccessValidator;
use Piwik\Plugins\TagManager\SystemSettings;
use Piwik\Plugins\TagManager\TagManager;
use Piwik\Plugins\TagManager\tests\Fixtures\TagManagerFixture;
use Piwik\Plugins\TagManager\tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;

/**
 * @group TagManager
 * @group Validator
 * @group ValidatorTest
 * @group Plugins
 */
class AccessValidatorTest extends IntegrationTestCase
{
    /**
     * @var AccessValidator
     */
    private $validator;

    /**
     * @var SystemSettings
     */
    private $settings;

    /**
     * @var TagManagerFixture
     */
    private $tagFixture;

    public function setUp(): void
    {
        parent::setUp();

        TagManager::$enableAutoContainerCreation = false;

        $this->settings = new SystemSettings();
        $this->validator = new AccessValidator($this->settings);

        Fixture::createWebsite('2014-01-02 03:04:05');
        $this->tagFixture = new TagManagerFixture();
        $this->tagFixture->setUpWebsite();
        $this->tagFixture->setUpContainers();
    }

    public function tearDown(): void
    {
        TagManager::$enableAutoContainerCreation = true;
        parent::tearDown();
    }

    public function test_checkWriteCapability()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_write Fake exception');

        $this->setUser();
        $this->validator->checkWriteCapability($idSite = 1);
    }

    public function test_checkWriteCapability_successWrite()
    {
        self::expectNotToPerformAssertions();

        $this->setWrite();
        $this->validator->checkWriteCapability($idSite = 1);
    }

    public function test_checkWriteCapability_successAdmin()
    {
        self::expectNotToPerformAssertions();

        $this->setAdmin();
        $this->validator->checkWriteCapability($idSite = 1);
    }

    public function test_checkWriteCapability_successSuperUser()
    {
        self::expectNotToPerformAssertions();

        $this->validator->checkWriteCapability($idSite = 1);
    }

    public function test_checkWriteCapability_successViewUserWithCapability()
    {
        self::expectNotToPerformAssertions();

        $this->setUser();
        FakeAccess::$idSitesCapabilities = array(TagManagerWrite::ID => array($idSite = 1));
        $this->validator->checkWriteCapability($idSite = 1);
    }

    public function test_checkPublishLiveEnvironmentCapability()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_publish_live_container Fake exception');

        $this->setUser();
        $this->validator->checkPublishLiveEnvironmentCapability($idSite = 1);
    }

    public function test_checkPublishLiveEnvironmentCapability_successAdmin()
    {
        self::expectNotToPerformAssertions();

        $this->setAdmin();
        $this->validator->checkPublishLiveEnvironmentCapability($idSite = 1);
    }

    public function test_checkPublishLiveEnvironmentCapability_successWriteUserWithCapability()
    {
        self::expectNotToPerformAssertions();

        $this->setUser();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($idSite = 1));
        $this->validator->checkPublishLiveEnvironmentCapability($idSite = 1);
    }

    public function test_checkPublishLiveEnvironmentCapability_successSuperUser()
    {
        self::expectNotToPerformAssertions();

        $this->validator->checkPublishLiveEnvironmentCapability($idSite = 1);
    }

    public function test_hasUseCustomTemplatesCapability()
    {
        $this->assertTrue($this->validator->hasUseCustomTemplatesCapability(1));
        $this->setUser();
        $this->assertFalse($this->validator->hasUseCustomTemplatesCapability(1));
        $this->setAdmin();
        $this->assertTrue($this->validator->hasUseCustomTemplatesCapability(1));
        $this->setWrite();
        $this->assertFalse($this->validator->hasUseCustomTemplatesCapability(1));
    }

    public function test_hasPublishLiveEnvironmentCapability()
    {
        $this->assertTrue($this->validator->hasPublishLiveEnvironmentCapability(1));
        $this->setUser();
        $this->assertFalse($this->validator->hasPublishLiveEnvironmentCapability(1));
        $this->setAdmin();
        $this->assertTrue($this->validator->hasPublishLiveEnvironmentCapability(1));
        $this->setWrite();
        $this->assertFalse($this->validator->hasPublishLiveEnvironmentCapability(1));
    }

    public function test_checkUseCustomTemplatesCapability()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setUser();
        $this->validator->checkUseCustomTemplatesCapability($idSite = 1);
    }

    public function test_checkUseCustomTemplatesCapability_noAccessWhenRequireSuperUser()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasSuperUserAccess Fake exception');

        $this->settings->restrictCustomTemplates->setValue(SystemSettings::CUSTOM_TEMPLATES_SUPERUSER);
        $this->setAdmin();
        $this->validator->checkUseCustomTemplatesCapability($idSite = 1);
    }

    public function test_checkUseCustomTemplatesCapability_successAdmin()
    {
        self::expectNotToPerformAssertions();

        $this->setAdmin();
        $this->validator->checkUseCustomTemplatesCapability($idSite = 1);
    }

    public function test_checkUseCustomTemplatesCapability_successSuperUser()
    {
        self::expectNotToPerformAssertions();

        $this->validator->checkUseCustomTemplatesCapability($idSite = 1);
    }

    public function test_checkViewPermission()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasViewAccess Fake exception');

        $this->setAnonymous();
        $this->validator->checkViewPermission($idSite = 1);
    }

    public function test_checkViewPermission_success()
    {
        self::expectNotToPerformAssertions();

        $this->setUser();
        $this->validator->checkViewPermission($idSite = 1);
    }

    public function test_checkSiteExists_whenSiteExists_noException()
    {
        self::expectNotToPerformAssertions();

        $this->validator->checkSiteExists($idSite = 1);
    }

    public function test_checkSiteExists_whenSiteNotExists_Exception()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('An unexpected website was found in the request');

        $this->validator->checkSiteExists($idSite = 999);
    }

    public function test_hasWriteCapability_anonymousWithoutViewCannot()
    {
        $this->setAnonymous();
        $this->assertFalse($this->validator->hasWriteCapability($idSite = 1));
    }

    public function test_hasWriteCapability_success_user()
    {
        $this->setUser();
        $this->assertFalse($this->validator->hasWriteCapability($idSite = 1));
    }

    public function test_hasWriteCapability_admin()
    {
        $this->setAdmin();
        $this->assertTrue($this->validator->hasWriteCapability($idSite = 1));
    }

    public function test_hasWriteCapability_success_Superuser()
    {
        $this->assertTrue($this->validator->hasWriteCapability($idSite = 1));
    }

    public function test_checkWriteCapabilityForContainerVersion_allowsWriteUserForDraftVersion()
    {
        self::expectNotToPerformAssertions();

        $this->setWrite();
        $this->validator->checkWriteCapabilityForContainerVersion(
            $this->tagFixture->idSite2,
            $this->tagFixture->idContainer1,
            $this->tagFixture->idContainer1DraftVersion
        );
    }

    public function test_checkWriteCapabilityForContainerVersion_throwsForWriteUserWhenVersionReleasedToLive()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_publish_live_container Fake exception');

        $this->setWrite();
        $this->validator->checkWriteCapabilityForContainerVersion(
            $this->tagFixture->idSite2,
            $this->tagFixture->idContainer1,
            $this->tagFixture->idContainer1Version4
        );
    }

    public function test_checkWriteCapabilityForContainerVersion_allowsUserWithPublishLiveCapability()
    {
        self::expectNotToPerformAssertions();

        $this->setWrite();
        FakeAccess::$idSitesCapabilities = array(PublishLiveContainer::ID => array($this->tagFixture->idSite2));
        $this->validator->checkWriteCapabilityForContainerVersion(
            $this->tagFixture->idSite2,
            $this->tagFixture->idContainer1,
            $this->tagFixture->idContainer1Version4
        );
    }

    public function test_checkWriteCapabilityForContainerVersion_throwsForWriteUserWhenVersionReleasedToStaging()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWrite();
        $this->validator->checkWriteCapabilityForContainerVersion(
            $this->tagFixture->idSite2,
            $this->tagFixture->idContainer1,
            $this->tagFixture->idContainer1Version5
        );
    }

    public function test_checkWriteCapabilityForContainerVersion_throwsForWriteUserWhenVersionNotReleased()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasCapability tagmanager_use_custom_templates Fake exception');

        $this->setWrite();
        $this->validator->checkWriteCapabilityForContainerVersion(
            $this->tagFixture->idSite2,
            $this->tagFixture->idContainer1,
            $this->tagFixture->idContainer1Version3
        );
    }

    public function test_checkWriteCapabilityForContainerVersion_allowsWriteUserWithCustomTemplatesCapabilityForVersionReleasedToStaging()
    {
        self::expectNotToPerformAssertions();

        $this->setWrite();
        FakeAccess::$idSitesCapabilities = array(UseCustomTemplates::ID => array($this->tagFixture->idSite2));
        $this->validator->checkWriteCapabilityForContainerVersion(
            $this->tagFixture->idSite2,
            $this->tagFixture->idContainer1,
            $this->tagFixture->idContainer1Version5
        );
    }

    public function test_checkWriteCapabilityForContainerVersion_throwsForWriteUserWhenVersionBelongsToOtherContainer()
    {
        $this->expectException(ThingNotFoundException::class);
        $this->expectExceptionCode(404);

        $this->setWrite();
        $this->validator->checkWriteCapabilityForContainerVersion(
            $this->tagFixture->idSite2,
            $this->tagFixture->idContainer1,
            $this->tagFixture->idContainer2DraftVersion
        );
    }

    public function test_checkWriteCapabilityForContainerVersion_looksUpAVersionOnlyOnce()
    {
        $versionsDao = $this->createMock(ContainerVersionsDao::class);
        $versionsDao->expects($this->once())->method('getVersion')->willReturn(['revision' => ContainerVersionsDao::REVISION_DRAFT]);
        $validator = new AccessValidator($this->settings, null, $versionsDao);

        $this->setWrite();
        $validator->checkWriteCapabilityForContainerVersion($this->tagFixture->idSite2, $this->tagFixture->idContainer1, 99);
        $validator->checkWriteCapabilityForContainerVersion($this->tagFixture->idSite2, $this->tagFixture->idContainer1, 99);
    }

    public function test_checkWriteCapabilityForContainerVersion_looksUpAVersionAgainThatWasNotFound()
    {
        $versionsDao = $this->createMock(ContainerVersionsDao::class);
        $versionsDao->expects($this->exactly(2))->method('getVersion')->willReturnOnConsecutiveCalls([], ['revision' => ContainerVersionsDao::REVISION_DRAFT]);
        $validator = new AccessValidator($this->settings, null, $versionsDao);

        $this->setWrite();
        try {
            $validator->checkWriteCapabilityForContainerVersion($this->tagFixture->idSite2, $this->tagFixture->idContainer1, 99);
            $this->fail('Expected the version not to be found');
        } catch (ThingNotFoundException $e) {
            // created later in the same request
        }
        $validator->checkWriteCapabilityForContainerVersion($this->tagFixture->idSite2, $this->tagFixture->idContainer1, 99);
    }

    public function test_checkUserHasTagManagerAccess_loggedInUserBelowMinimumRoleGets403()
    {
        $this->settings->restrictTagManagerAccess->setValue(SystemSettings::USER_PERMISSON_LIST[2]);
        $this->setUser();

        $this->expectException(NoPrivilegesException::class);
        $this->expectExceptionCode(403);
        $this->validator->checkUserHasTagManagerAccess(1);
    }

    public function test_checkUserHasTagManagerAccess_anonymousUserIsAskedToLogIn()
    {
        $this->settings->restrictTagManagerAccess->setValue(SystemSettings::USER_PERMISSON_LIST[2]);
        $this->setAnonymous();

        $this->expectException(NoAccessException::class);
        $this->validator->checkUserHasTagManagerAccess(1);
    }

    protected function setAnonymous()
    {
        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'anonymous';
        FakeAccess::$idSitesView = array();
        FakeAccess::$idSitesAdmin = array();
    }

    protected function setUser()
    {
        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesView = array(1,3);
        FakeAccess::$idSitesAdmin = array();
    }

    protected function setWrite()
    {
        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesView = array();
        FakeAccess::$idSitesWrite = array(1,3, $this->tagFixture->idSite2);
        FakeAccess::$idSitesAdmin = array();
    }

    protected function setAdmin()
    {
        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesView = array();
        FakeAccess::$idSitesAdmin = array(1,3);
    }

    public function provideContainerConfig()
    {
        return array(
            'Piwik\Access' => new FakeAccess()
        );
    }
}
