<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration;

use Piwik\API\Request;
use Piwik\Plugin\Manager as PluginManager;
use Piwik\Plugins\TagManager\Template\Trigger\PageViewTrigger;
use Piwik\Plugins\TagManager\tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;
use Piwik\Tests\Framework\TestingEnvironmentManipulator;

/**
 * Which calls to the API are logged in the activity log
 *
 * @group TagManager
 * @group ActivityLoggingTest
 * @group Plugins
 */
class ActivityLoggingTest extends IntegrationTestCase
{
    private const TRIGGER_ADDED = 'TagManager/TriggerAdded';
    private const TRIGGER_DELETED = 'TagManager/TriggerDeleted';

    /**
     * @var int
     */
    private $idSite;

    /**
     * @var string
     */
    private $idContainer;

    /**
     * @var int
     */
    private $idContainerVersion;

    public static function setUpBeforeClass(): void
    {
        if (self::hasActivityLog()) {
            self::$fixture->extraPluginsToLoad[] = 'ActivityLog';
            TestingEnvironmentManipulator::$extraPluginsToLoad = self::$fixture->extraPluginsToLoad;
        }

        parent::setUpBeforeClass();

        if (self::hasActivityLog()) {
            $pluginManager = PluginManager::getInstance();
            $pluginManager->installLoadedPlugins();
            $pluginManager->activatePlugin('ActivityLog');
        }
    }

    public function setUp(): void
    {
        parent::setUp();

        $this->idSite = Fixture::createWebsite('2018-01-01 00:00:00');
        $this->idContainer = $this->createDefaultContainer();
        $container = Request::processRequest('TagManager.getContainer', ['idSite' => $this->idSite, 'idContainer' => $this->idContainer]);
        $this->idContainerVersion = (int) $container['draft']['idcontainerversion'];
    }

    public function testCallsMadeDirectlyAreLogged()
    {
        $before = $this->countActivities(self::TRIGGER_ADDED);
        $idTrigger = Request::processRequest('TagManager.addContainerTrigger', $this->getTriggerParameters('direct'));
        $this->assertSame($before + 1, $this->countActivities(self::TRIGGER_ADDED));

        $before = $this->countActivities(self::TRIGGER_DELETED);
        Request::processRequest('TagManager.deleteContainerTrigger', $this->getTriggerIdParameters($idTrigger));
        $this->assertSame($before + 1, $this->countActivities(self::TRIGGER_DELETED));
    }

    public function testCallsMadeInsideABulkRequestAreLogged()
    {
        $before = $this->countActivities(self::TRIGGER_ADDED);
        $result = $this->runInBulkRequest('TagManager.addContainerTrigger', $this->getTriggerParameters('bulk'));
        $this->assertSame($before + 1, $this->countActivities(self::TRIGGER_ADDED));

        $idTrigger = $result[0]['value'];

        $before = $this->countActivities(self::TRIGGER_DELETED);
        $this->runInBulkRequest('TagManager.deleteContainerTrigger', $this->getTriggerIdParameters($idTrigger));
        $this->assertSame($before + 1, $this->countActivities(self::TRIGGER_DELETED));
    }

    public function testEntitiesOfTheDefaultContainerAreNotLoggedOnTheirOwn()
    {
        $before = $this->countActivities(self::TRIGGER_ADDED);
        $this->createDefaultContainer();
        $this->assertSame($before, $this->countActivities(self::TRIGGER_ADDED));
    }

    public function testEntitiesOfTheDefaultContainerAreNotLoggedOnTheirOwnInsideABulkRequest()
    {
        $this->deleteContainers();

        $before = $this->countActivities(self::TRIGGER_ADDED);
        $result = $this->runInBulkRequest('TagManager.createDefaultContainerForSite', ['idSite' => $this->idSite]);
        $this->assertNotEmpty($result[0]['value']);
        $this->assertSame($before, $this->countActivities(self::TRIGGER_ADDED));
    }

    public function testEntitiesReplacedByAnImportAreNotLoggedOnTheirOwn()
    {
        $export = Request::processRequest('TagManager.exportContainerVersion', [
            'idSite' => $this->idSite,
            'idContainer' => $this->idContainer,
        ]);

        $addedBefore = $this->countActivities(self::TRIGGER_ADDED);
        $deletedBefore = $this->countActivities(self::TRIGGER_DELETED);

        Request::processRequest('TagManager.importContainerVersion', [
            'exportedContainerVersion' => json_encode($export),
            'idSite' => $this->idSite,
            'idContainer' => $this->idContainer,
        ]);

        $this->assertSame($addedBefore, $this->countActivities(self::TRIGGER_ADDED));
        $this->assertSame($deletedBefore, $this->countActivities(self::TRIGGER_DELETED));
    }

    public function testAnIdThatIsNotAnIntegerIsRejectedAndNothingIsDeleted()
    {
        $idTrigger = Request::processRequest('TagManager.addContainerTrigger', $this->getTriggerParameters('kept'));

        $parameters = $this->getTriggerIdParameters($idTrigger);
        $parameters['idTrigger'] = $idTrigger . 'x';

        try {
            Request::processRequest('TagManager.deleteContainerTrigger', $parameters);
            $this->fail('An id that is not an integer must be rejected');
        } catch (\Exception $e) {
            $this->assertStringContainsString('idTrigger', $e->getMessage());
        }

        $trigger = Request::processRequest('TagManager.getContainerTrigger', $this->getTriggerIdParameters($idTrigger));
        $this->assertSame($idTrigger, (int) $trigger['idtrigger']);
    }

    private function createDefaultContainer(): string
    {
        // the site was created with a default container, and its name must be unique
        $this->deleteContainers();

        return Request::processRequest('TagManager.createDefaultContainerForSite', ['idSite' => $this->idSite]);
    }

    private function deleteContainers(): void
    {
        foreach (Request::processRequest('TagManager.getContainers', ['idSite' => $this->idSite]) as $container) {
            Request::processRequest('TagManager.deleteContainer', ['idSite' => $this->idSite, 'idContainer' => $container['idcontainer']]);
        }
    }

    private function getTriggerParameters(string $name): array
    {
        return [
            'idSite' => $this->idSite,
            'idContainer' => $this->idContainer,
            'idContainerVersion' => $this->idContainerVersion,
            'type' => PageViewTrigger::ID,
            'name' => $name,
        ];
    }

    private function getTriggerIdParameters(int $idTrigger): array
    {
        return [
            'idSite' => $this->idSite,
            'idContainer' => $this->idContainer,
            'idContainerVersion' => $this->idContainerVersion,
            'idTrigger' => $idTrigger,
        ];
    }

    private function runInBulkRequest(string $method, array $parameters): array
    {
        $url = http_build_query(['method' => $method] + $parameters);

        return Request::processRequest('API.getBulkRequest', ['urls' => [$url]]);
    }

    private function countActivities(string $type): int
    {
        if (!self::hasActivityLog()) {
            $this->markTestSkipped('The ActivityLog plugin is not installed.');
        }

        $entries = Request::processRequest('ActivityLog.getEntries', ['limit' => 1000, 'filter_limit' => -1]);

        return count(array_filter($entries, function ($entry) use ($type) {
            return $entry['type'] === $type;
        }));
    }

    private static function hasActivityLog(): bool
    {
        return is_dir(PIWIK_INCLUDE_PATH . '/plugins/ActivityLog');
    }

    public function provideContainerConfig()
    {
        return [
            'Piwik\Access' => new FakeAccess(),
        ];
    }

    protected static function configureFixture($fixture)
    {
        parent::configureFixture($fixture);
        $fixture->createSuperUser = true;
    }
}
