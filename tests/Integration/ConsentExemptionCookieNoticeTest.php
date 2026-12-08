<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration;

use Piwik\Config;
use Piwik\Container\StaticContainer;
use Piwik\Date;
use Piwik\Notification\Manager as NotificationManager;
use Piwik\Option;
use Piwik\Plugins\TagManager\API;
use Piwik\Plugins\TagManager\ConsentExemptionCookieNotice;
use Piwik\Plugins\TagManager\Context\WebContext;
use Piwik\Plugins\TagManager\Controller;
use Piwik\Plugins\TagManager\Dao\ContainerReleaseDao;
use Piwik\Plugins\TagManager\Dao\VariablesDao;
use Piwik\Plugins\TagManager\Model\Environment;
use Piwik\Plugins\TagManager\TagManager;
use Piwik\Plugins\TagManager\Template\Variable\MatomoConfigurationVariable;
use Piwik\Plugins\TagManager\tests\Framework\Mock\FakeAccessTagManager;
use Piwik\Plugins\TagManager\tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;

/**
 * @group TagManager
 * @group ConsentExemptionCookieNoticeTest
 * @group Plugins
 */
class ConsentExemptionCookieNoticeTest extends IntegrationTestCase
{
    private const UPDATED_AT = '2026-12-10 10:00:00';
    private const BEFORE_UPDATE = '2026-12-01 10:00:00';
    private const AFTER_UPDATE = '2026-12-11 10:00:00';

    private const ID_CONTAINER_VERSION = 5;

    private const NOTICE_ID = 'data-id="TagManager_ConsentExemptionCookies"';

    /**
     * @var int
     */
    private $idSite;

    /**
     * @var bool
     */
    private $sessionWasEnabled;

    /**
     * @var VariablesDao
     */
    private $variablesDao;

    /**
     * @var ConsentExemptionCookieNotice
     */
    private $notice;

    public function setUp(): void
    {
        parent::setUp();

        TagManager::$enableAutoContainerCreation = false;
        FakeAccess::clearAccess(true);
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'enabled'];

        $this->idSite = Fixture::createWebsite('2014-03-04 05:06:07');
        $this->variablesDao = StaticContainer::get(VariablesDao::class);
        $this->notice = StaticContainer::get(ConsentExemptionCookieNotice::class);
        Option::set(ConsentExemptionCookieNotice::OPTION_UPDATED_AT, self::UPDATED_AT);

        // notifications are only kept while the session is usable, which the CLI doesn't mark it as
        $this->sessionWasEnabled = \Zend_Session::isWritable() && \Zend_Session::isReadable();
        $_SESSION = [];
        $this->setSessionEnabled(true);
    }

    public function tearDown(): void
    {
        $_GET = [];
        NotificationManager::cancelAllNotifications();
        $this->setSessionEnabled($this->sessionWasEnabled);
        FakeAccess::clearAccess(true);
        TagManager::$enableAutoContainerCreation = true;
        parent::tearDown();
    }

    public function test_listsAVariablePublishedBeforeTheUpdateWithTheOptionAndNoCookieOption()
    {
        $this->addMatomoConfiguration(self::ID_CONTAINER_VERSION, 'Matomo config', ['requireConsentForRestrictedData' => true]);

        $this->assertSame(['Matomo config'], $this->getVariablesToReview(self::BEFORE_UPDATE));
    }

    public function test_listsEachAffectedVariableOnce()
    {
        $this->addMatomoConfiguration(self::ID_CONTAINER_VERSION, 'First', ['requireConsentForRestrictedData' => true]);
        $this->addMatomoConfiguration(self::ID_CONTAINER_VERSION, 'Second', ['requireConsentForRestrictedData' => true]);

        $this->assertSame(['First', 'Second'], $this->notice->getVariablesToReview($this->idSite, [
            $this->release(Environment::ENVIRONMENT_LIVE, self::BEFORE_UPDATE),
            $this->release('staging', self::BEFORE_UPDATE),
        ]));
    }

    /**
     * @dataProvider getParametersNotSettingCookiesWithoutConsent
     */
    public function test_ignoresAVariableThatDoesNotSetCookiesWithoutConsent(array $parameters)
    {
        $this->addMatomoConfiguration(self::ID_CONTAINER_VERSION, 'Matomo config', $parameters);

        $this->assertSame([], $this->getVariablesToReview(self::BEFORE_UPDATE));
    }

    public function getParametersNotSettingCookiesWithoutConsent(): iterable
    {
        yield 'option not selected' => [['requireConsentForRestrictedData' => false]];
        yield 'with Require Cookie Consent' => [['requireConsentForRestrictedData' => true, 'requireCookieConsent' => true]];
        yield 'with Disable Cookies' => [['requireConsentForRestrictedData' => true, 'disableCookies' => true]];
        yield 'with Require Consent' => [['requireConsentForRestrictedData' => true, 'requireConsent' => true]];
    }

    public function test_ignoresAVersionPublishedAfterTheUpdate()
    {
        $this->addMatomoConfiguration(self::ID_CONTAINER_VERSION, 'Matomo config', ['requireConsentForRestrictedData' => true]);

        $this->assertSame([], $this->getVariablesToReview(self::AFTER_UPDATE));
    }

    public function test_ignoresThePreviewRelease()
    {
        $this->addMatomoConfiguration(self::ID_CONTAINER_VERSION, 'Matomo config', ['requireConsentForRestrictedData' => true]);

        $this->assertSame([], $this->notice->getVariablesToReview($this->idSite, [
            $this->release(Environment::ENVIRONMENT_PREVIEW, self::BEFORE_UPDATE),
        ]));
    }

    public function test_ignoresOtherVariableTypes()
    {
        $this->variablesDao->createVariable($this->idSite, self::ID_CONTAINER_VERSION, 'Constant', 'Constant', ['requireConsentForRestrictedData' => true], false, [], self::BEFORE_UPDATE);

        $this->assertSame([], $this->getVariablesToReview(self::BEFORE_UPDATE));
    }

    public function test_listsNothingWhenTheUpdateDidNotRun()
    {
        Option::delete(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);
        $this->addMatomoConfiguration(self::ID_CONTAINER_VERSION, 'Matomo config', ['requireConsentForRestrictedData' => true]);

        $this->assertSame([], $this->getVariablesToReview(self::BEFORE_UPDATE));
    }

    public function test_listsNothingWhileTheFeatureFlagIsOff()
    {
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'disabled'];
        $this->addMatomoConfiguration(self::ID_CONTAINER_VERSION, 'Matomo config', ['requireConsentForRestrictedData' => true]);

        $this->assertSame([], $this->getVariablesToReview(self::BEFORE_UPDATE));
    }

    public function test_listsAVariableStillLiveInAnotherEnvironment()
    {
        $this->addMatomoConfiguration(self::ID_CONTAINER_VERSION, 'Matomo config', ['requireConsentForRestrictedData' => true]);

        $this->assertSame(['Matomo config'], $this->notice->getVariablesToReview($this->idSite, [
            ['environment' => Environment::ENVIRONMENT_LIVE, 'release_date' => self::AFTER_UPDATE, 'idcontainerversion' => self::ID_CONTAINER_VERSION + 1],
            $this->release('staging', self::BEFORE_UPDATE),
        ]));
    }

    public function test_recordUpdate_storesTheCurrentTimeWhileAVersionNeedsReviewing()
    {
        $this->addLiveContainerWithTheOption();
        Option::delete(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);
        $before = Date::now()->getDatetime();

        $this->notice->recordUpdate();

        $updatedAt = Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);
        $this->assertGreaterThanOrEqual($before, $updatedAt);
        $this->assertLessThanOrEqual(Date::now()->getDatetime(), $updatedAt);
    }

    public function test_recordUpdate_storesNothingWhenNoVersionNeedsReviewing()
    {
        Option::delete(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);

        $this->notice->recordUpdate();

        $this->assertFalse(Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_forgetUpdate_removesItOnceEveryVersionWasPublishedAgain()
    {
        $idContainer = $this->addLiveContainerWithTheOption();
        $idContainerVersion = (int) API::getInstance()->getContainer($this->idSite, $idContainer)['draft']['idcontainerversion'];
        StaticContainer::get(ContainerReleaseDao::class)->releaseVersion($this->idSite, $idContainer, $idContainerVersion, Environment::ENVIRONMENT_LIVE, 'superUserLogin', self::AFTER_UPDATE);

        $this->notice->forgetUpdateOnceNothingIsLeftToReview();

        $this->assertFalse(Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_forgetUpdate_ignoresADeletedContainer()
    {
        $idContainer = $this->addLiveContainerWithTheOption();
        API::getInstance()->deleteContainer($this->idSite, $idContainer);

        $this->notice->forgetUpdateOnceNothingIsLeftToReview();

        $this->assertFalse(Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_forgetUpdate_keepsItWhileAVersionNeedsReviewing_evenWithTheFeatureFlagOff()
    {
        $this->addLiveContainerWithTheOption();
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'disabled'];

        $this->notice->forgetUpdateOnceNothingIsLeftToReview();

        $this->assertSame(self::UPDATED_AT, Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_containerPage_showsTheNoticeNamingTheVariable()
    {
        $idContainer = $this->addLiveContainerWithTheOption();

        $html = $this->renderVariablesPage($idContainer);

        $this->assertStringContainsString(self::NOTICE_ID, $html);
        $this->assertStringContainsString('selects it in &quot;Matomo config&quot; without', $html);
    }

    public function test_containerPage_hidesTheNoticeFromUsersWhoCannotEditTheContainer()
    {
        $idContainer = $this->addLiveContainerWithTheOption();
        FakeAccess::clearAccess(false, [], [$this->idSite], 'viewUser');

        $html = $this->renderVariablesPage($idContainer);

        $this->assertStringNotContainsString(self::NOTICE_ID, $html);
    }

    private function addLiveContainerWithTheOption(): string
    {
        $idContainer = API::getInstance()->addContainer($this->idSite, WebContext::ID, 'Container');
        $idContainerVersion = (int) API::getInstance()->getContainer($this->idSite, $idContainer)['draft']['idcontainerversion'];
        $this->addMatomoConfiguration($idContainerVersion, 'Matomo config', ['requireConsentForRestrictedData' => true]);
        StaticContainer::get(ContainerReleaseDao::class)->releaseVersion($this->idSite, $idContainer, $idContainerVersion, Environment::ENVIRONMENT_LIVE, 'superUserLogin', self::BEFORE_UPDATE);

        return $idContainer;
    }

    private function renderVariablesPage(string $idContainer): string
    {
        $_GET = ['idSite' => $this->idSite, 'idContainer' => $idContainer, 'period' => 'day', 'date' => 'yesterday'];

        return StaticContainer::getContainer()->make(Controller::class)->manageVariables();
    }

    private function addMatomoConfiguration(int $idContainerVersion, string $name, array $parameters): void
    {
        $this->variablesDao->createVariable($this->idSite, $idContainerVersion, MatomoConfigurationVariable::ID, $name, $parameters, false, [], self::BEFORE_UPDATE);
    }

    private function getVariablesToReview(string $releaseDate): array
    {
        return $this->notice->getVariablesToReview($this->idSite, [$this->release(Environment::ENVIRONMENT_LIVE, $releaseDate)]);
    }

    private function release(string $environment, string $releaseDate): array
    {
        return ['environment' => $environment, 'release_date' => $releaseDate, 'idcontainerversion' => self::ID_CONTAINER_VERSION];
    }

    private function setSessionEnabled(bool $enabled): void
    {
        foreach (['_readable', '_writable'] as $flag) {
            (new \ReflectionProperty(\Zend_Session_Abstract::class, $flag))->setValue(null, $enabled);
        }
    }

    public function provideContainerConfig()
    {
        return [
            'Piwik\Access' => new FakeAccessTagManager(),
        ];
    }
}
