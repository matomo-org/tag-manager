<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration;

use Piwik\Container\StaticContainer;
use Piwik\Option;
use Piwik\Plugin\Manager as PluginManager;
use Piwik\Plugins\TagManager\API;
use Piwik\Plugins\TagManager\Commands\RecordConsentExemptionCookiesUpdate;
use Piwik\Plugins\TagManager\ConsentExemptionCookieNotice;
use Piwik\Plugins\TagManager\Context\WebContext;
use Piwik\Plugins\TagManager\Dao\TagsDao;
use Piwik\Plugins\TagManager\Dao\VariablesDao;
use Piwik\Plugins\TagManager\TagManager;
use Piwik\Plugins\TagManager\Tasks;
use Piwik\Plugins\TagManager\Template\Tag\MatomoTag;
use Piwik\Plugins\TagManager\Template\Variable\MatomoConfigurationVariable;
use Piwik\Plugins\TagManager\Updates_6_1_0_b3;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\TestCase\ConsoleCommandTestCase;
use Piwik\Updater;

/**
 * The update step, console command, daily task and uninstall hook of the consent-exemption cookie notice.
 *
 * @group TagManager
 * @group ConsentExemptionCookieWiringTest
 * @group Plugins
 */
class ConsentExemptionCookieWiringTest extends ConsoleCommandTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        TagManager::$enableAutoContainerCreation = false;
        $idSite = Fixture::createWebsite('2014-03-04 05:06:07');
        $idContainer = API::getInstance()->addContainer($idSite, WebContext::ID, 'Container');
        $idDraftVersion = (int) API::getInstance()->getContainer($idSite, $idContainer)['draft']['idcontainerversion'];

        // a draft variable saved before the change, which a Matomo tag uses: it needs reviewing
        StaticContainer::get(VariablesDao::class)->createVariable($idSite, $idDraftVersion, MatomoConfigurationVariable::ID, 'Matomo config', ['requireConsentForRestrictedData' => true], false, [], '2020-01-01 00:00:00');
        StaticContainer::get(TagsDao::class)->createTag($idSite, $idDraftVersion, MatomoTag::ID, 'Matomo tag', [MatomoTag::PARAM_MATOMO_CONFIG => '{{Matomo config}}'], [], [], 'unlimited', 0, 999, null, null, '2020-01-01 00:00:00');
        TagManager::$enableAutoContainerCreation = true;
    }

    public function setUp(): void
    {
        parent::setUp();

        Option::delete(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);
    }

    public function test_command_recordsTheDate()
    {
        $result = $this->applicationTester->run(['command' => RecordConsentExemptionCookiesUpdate::NAME]);

        $this->assertSame(0, $result, $this->getCommandDisplayOutputErrorMessage());
        $this->assertNotEmpty(Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_update_listsTheCommandAndRecordsTheDate()
    {
        require_once PIWIK_INCLUDE_PATH . '/plugins/TagManager/Updates/6.1.0-b3.php';
        $migrations = (new Updates_6_1_0_b3())->getMigrations($this->createMock(Updater::class));

        $this->assertCount(1, $migrations);
        $this->assertSame('./console ' . RecordConsentExemptionCookiesUpdate::NAME, (string) $migrations[0]);

        $migrations[0]->exec();

        $this->assertNotEmpty(Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    public function test_tasks_scheduleTheDailyCleanup()
    {
        $tasks = StaticContainer::get(Tasks::class);
        $tasks->schedule();

        $methods = array_map(function ($task) {
            return $task->getMethodName();
        }, $tasks->getScheduledTasks());

        $this->assertContains('forgetConsentExemptionCookiesUpdate', $methods);
    }

    public function test_uninstall_forgetsTheDate()
    {
        Option::set(ConsentExemptionCookieNotice::OPTION_UPDATED_AT, '2026-12-10 10:00:00');
        $plugin = PluginManager::getInstance()->getLoadedPlugin('TagManager');

        $plugin->uninstall();
        $plugin->install();

        $this->assertFalse(Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }
}
