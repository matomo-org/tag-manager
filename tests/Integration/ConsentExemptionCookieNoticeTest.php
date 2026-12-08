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
use Piwik\Plugins\TagManager\Dao\ContainerVersionsDao;
use Piwik\Plugins\TagManager\Dao\TagsDao;
use Piwik\Plugins\TagManager\Dao\VariablesDao;
use Piwik\Plugins\TagManager\Model\Environment;
use Piwik\Plugins\TagManager\TagManager;
use Piwik\Plugins\TagManager\Template\Tag\MatomoTag;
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

    private const VARIABLE = 'Matomo config';
    private const AFFECTED = ['requireConsentForRestrictedData' => true];

    private const NOTICE_ID = 'data-id="TagManager_ConsentExemptionCookies"';

    /**
     * @var int
     */
    private $idSite;

    /**
     * @var string
     */
    private $idContainer;

    /**
     * @var bool
     */
    private $sessionWasEnabled;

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
        $this->idContainer = API::getInstance()->addContainer($this->idSite, WebContext::ID, 'Container');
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

    public function test_listsAVariableOfAPublishedVersionCreatedBeforeTheChange()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);

        $this->assertSame([self::VARIABLE], $this->getVariablesToReview());
    }

    public function test_listsAVersionCreatedBeforeTheChangeThatIsPublishedAgainAfterIt()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::AFTER_UPDATE]);

        $this->assertSame([self::VARIABLE], $this->getVariablesToReview());
    }

    public function test_listsEachAffectedVariableOnce()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, ['First' => self::AFFECTED, 'Second' => self::AFFECTED], [
            Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE,
            'staging' => self::BEFORE_UPDATE,
        ]);

        $this->assertSame(['First', 'Second'], $this->getVariablesToReview());
    }

    public function test_listsAVersionStillPublishedInAnotherEnvironment()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], ['staging' => self::BEFORE_UPDATE]);
        $this->addVersion('v2', self::AFTER_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::AFTER_UPDATE]);

        $this->assertSame([self::VARIABLE], $this->getVariablesToReview());
    }

    /**
     * @dataProvider getParametersNotSettingCookiesWithoutConsent
     */
    public function test_ignoresAVariableThatDoesNotSetCookiesWithoutConsent(array $parameters)
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => $parameters], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);

        $this->assertSame([], $this->getVariablesToReview());
    }

    public function getParametersNotSettingCookiesWithoutConsent(): iterable
    {
        yield 'option not selected' => [['requireConsentForRestrictedData' => false]];
        yield 'with Require Cookie Consent' => [['requireConsentForRestrictedData' => true, 'requireCookieConsent' => true]];
        yield 'with Disable Cookies' => [['requireConsentForRestrictedData' => true, 'disableCookies' => true]];
        yield 'with Require Consent' => [['requireConsentForRestrictedData' => true, 'requireConsent' => true]];
    }

    public function test_ignoresAVariableNoMatomoTagUses()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE], false);

        $this->assertSame([], $this->getVariablesToReview());
    }

    /**
     * @dataProvider getReferencesTheContainerResolves
     */
    public function test_listsAVariableAMatomoTagReferencesAsTheContainerResolvesIt(string $reference)
    {
        $idContainerVersion = $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE], false);
        StaticContainer::get(TagsDao::class)->createTag($this->idSite, $idContainerVersion, MatomoTag::ID, 'Matomo tag', [MatomoTag::PARAM_MATOMO_CONFIG => $reference], [], [], 'unlimited', 0, 999, null, null, self::BEFORE_UPDATE);

        $this->assertSame([self::VARIABLE], $this->getVariablesToReview());
    }

    public function getReferencesTheContainerResolves(): iterable
    {
        yield 'spaces inside the braces' => ['{{ Matomo config }}'];
        yield 'other case' => ['{{matomo CONFIG}}'];
    }

    public function test_ignoresAVariableOnlyAPausedMatomoTagUses()
    {
        $idContainerVersion = $this->addVersion('v1', self::BEFORE_UPDATE, [], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);
        $this->addVariableAndTag($idContainerVersion, self::VARIABLE, self::AFFECTED, true, self::BEFORE_UPDATE, TagsDao::STATUS_PAUSED);

        $this->assertSame([], $this->getVariablesToReview());
    }

    public function test_listsADraftVariableSavedBeforeTheChange()
    {
        $this->addVariableAndTag($this->getDraftVersion(), self::VARIABLE, self::AFFECTED, true);

        $this->assertSame([self::VARIABLE], $this->getVariablesToReview());
    }

    public function test_ignoresADraftVariableSavedAfterTheChange()
    {
        $this->addVariableAndTag($this->getDraftVersion(), self::VARIABLE, self::AFFECTED, true, self::AFTER_UPDATE);

        $this->assertSame([], $this->getVariablesToReview());
    }

    public function test_ignoresAVersionCreatedAfterTheChange()
    {
        $this->addVersion('v1', self::AFTER_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::AFTER_UPDATE]);

        $this->assertSame([], $this->getVariablesToReview());
    }

    public function test_ignoresThePreviewRelease()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_PREVIEW => self::BEFORE_UPDATE]);

        $this->assertSame([], $this->getVariablesToReview());
    }

    public function test_ignoresAVersionThatIsNotPublished()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], []);

        $this->assertSame([], $this->getVariablesToReview());
    }

    public function test_ignoresOtherContainers()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);
        $this->idContainer = API::getInstance()->addContainer($this->idSite, WebContext::ID, 'Other container');

        $this->assertSame([], $this->getVariablesToReview());
    }

    public function test_listsNothingWhenTheUpdateDidNotRun()
    {
        Option::delete(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);

        $this->assertSame([], $this->getVariablesToReview());
    }

    public function test_listsNothingWhileTheFeatureFlagIsOff()
    {
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'disabled'];
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);

        $this->assertSame([], $this->getVariablesToReview());
    }

    public function test_recordUpdate_storesTheCurrentTimeWhileAVersionNeedsReviewing()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);
        Option::delete(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);
        $before = Date::now()->getDatetime();

        $this->notice->recordUpdate();

        $updatedAt = Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);
        $this->assertGreaterThanOrEqual($before, $updatedAt);
        $this->assertLessThanOrEqual(Date::now()->getDatetime(), $updatedAt);
    }

    public function test_recordUpdate_keepsTheDateItFirstRecorded()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);

        $this->notice->recordUpdate();

        $this->assertSame(self::UPDATED_AT, Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_recordUpdate_storesNothingWhenNoVersionNeedsReviewing()
    {
        Option::delete(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);

        $this->notice->recordUpdate();

        $this->assertFalse(Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_forgetUpdate_keepsItWhileAnOlderVersionCouldBePublishedAgain()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], []);

        $this->notice->forgetUpdateOnceNothingIsLeftToReview();

        $this->assertSame(self::UPDATED_AT, Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_forgetUpdate_keepsItWhileAVersionNeedsReviewing_evenWithTheFeatureFlagOff()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);
        Config::getInstance()->FeatureFlags = ['HybridTracking_feature' => 'disabled'];

        $this->notice->forgetUpdateOnceNothingIsLeftToReview();

        $this->assertSame(self::UPDATED_AT, Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_forgetUpdate_removesItOnceTheOlderVersionsAreDeleted()
    {
        $idContainerVersion = $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], []);
        StaticContainer::get(ContainerVersionsDao::class)->deleteVersion($this->idSite, $idContainerVersion, self::AFTER_UPDATE);

        $this->notice->forgetUpdateOnceNothingIsLeftToReview();

        $this->assertFalse(Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_forgetUpdate_ignoresADeletedContainer()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);
        API::getInstance()->deleteContainer($this->idSite, $this->idContainer);

        $this->notice->forgetUpdateOnceNothingIsLeftToReview();

        $this->assertFalse(Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_forgetUpdate_keepsItWhileADraftVariableSavedBeforeTheChangeNeedsReviewing()
    {
        $this->addVariableAndTag($this->getDraftVersion(), self::VARIABLE, self::AFFECTED, true);

        $this->notice->forgetUpdateOnceNothingIsLeftToReview();

        $this->assertSame(self::UPDATED_AT, Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_forgetUpdate_removesItOnceTheDraftVariableIsSavedAgain()
    {
        $this->addVariableAndTag($this->getDraftVersion(), self::VARIABLE, self::AFFECTED, true, self::AFTER_UPDATE);

        $this->notice->forgetUpdateOnceNothingIsLeftToReview();

        $this->assertFalse(Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_forgetUpdate_looksPastAFullBatchOfVariablesThatDoNotNeedReviewing()
    {
        $idContainerVersion = $this->addVersion('v1', self::BEFORE_UPDATE, [], []);
        for ($i = 0; $i < 100; $i++) {
            $this->addVariableAndTag($idContainerVersion, 'Reviewed ' . $i, ['requireConsentForRestrictedData' => true, 'requireCookieConsent' => true], false);
        }
        $this->addVariableAndTag($idContainerVersion, self::VARIABLE, self::AFFECTED, true);

        $this->notice->forgetUpdateOnceNothingIsLeftToReview();

        $this->assertSame(self::UPDATED_AT, Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_containerPage_showsTheNoticeNamingTheVariable()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);

        $html = $this->renderVariablesPage();

        $this->assertStringContainsString(self::NOTICE_ID, $html);
        $this->assertStringContainsString('selects it in &quot;Matomo config&quot; without', $html);
    }

    public function test_containerPage_hidesTheNoticeFromUsersWhoCannotEditTheContainer()
    {
        $this->addVersion('v1', self::BEFORE_UPDATE, [self::VARIABLE => self::AFFECTED], [Environment::ENVIRONMENT_LIVE => self::BEFORE_UPDATE]);
        FakeAccess::clearAccess(false, [], [$this->idSite], 'viewUser');

        $html = $this->renderVariablesPage();

        $this->assertStringNotContainsString(self::NOTICE_ID, $html);
    }

    /**
     * @param array<string, array<string, bool>> $variables Parameters by variable name.
     * @param array<string, string> $releases Release date by environment.
     */
    private function addVersion(string $name, string $createdDate, array $variables, array $releases, bool $usedByATag = true): int
    {
        $idContainerVersion = (int) StaticContainer::get(ContainerVersionsDao::class)->createVersion($this->idSite, $this->idContainer, $name, '', $createdDate);

        foreach ($variables as $variableName => $parameters) {
            $this->addVariableAndTag($idContainerVersion, $variableName, $parameters, $usedByATag);
        }

        foreach ($releases as $environment => $releaseDate) {
            StaticContainer::get(ContainerReleaseDao::class)->releaseVersion($this->idSite, $this->idContainer, $idContainerVersion, $environment, 'superUserLogin', $releaseDate);
        }

        return $idContainerVersion;
    }

    private function addVariableAndTag(int $idContainerVersion, string $variableName, array $parameters, bool $usedByATag, string $savedDate = self::BEFORE_UPDATE, string $tagStatus = TagsDao::STATUS_ACTIVE): void
    {
        StaticContainer::get(VariablesDao::class)->createVariable($this->idSite, $idContainerVersion, MatomoConfigurationVariable::ID, $variableName, $parameters, false, [], $savedDate);

        if ($usedByATag) {
            StaticContainer::get(TagsDao::class)->createTag($this->idSite, $idContainerVersion, MatomoTag::ID, 'Tag ' . $variableName, [MatomoTag::PARAM_MATOMO_CONFIG => '{{' . $variableName . '}}'], [], [], 'unlimited', 0, 999, null, null, $savedDate, '', $tagStatus);
        }
    }

    private function getDraftVersion(): int
    {
        return (int) API::getInstance()->getContainer($this->idSite, $this->idContainer)['draft']['idcontainerversion'];
    }

    private function getVariablesToReview(): array
    {
        return $this->notice->getVariablesToReview($this->idSite, $this->idContainer);
    }

    private function renderVariablesPage(): string
    {
        $_GET = ['idSite' => $this->idSite, 'idContainer' => $this->idContainer, 'period' => 'day', 'date' => 'yesterday'];

        return StaticContainer::getContainer()->make(Controller::class)->manageVariables();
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
