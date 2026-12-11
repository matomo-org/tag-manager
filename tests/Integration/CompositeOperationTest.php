<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration;

use Piwik\API\Request;
use Piwik\DI;
use Piwik\Plugins\TagManager\API\CompositeOperation;
use Piwik\Plugins\TagManager\Template\Trigger\PageViewTrigger;
use Piwik\Plugins\TagManager\tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;

/**
 * Which API calls are made by an operation that builds a container out of several entities. The activities of these
 * calls are not logged on their own, every other call is, so this covers that decision without the ActivityLog plugin.
 *
 * @group TagManager
 * @group CompositeOperationTest
 * @group Plugins
 */
class CompositeOperationTest extends IntegrationTestCase
{
    /**
     * For each call to add or delete a trigger, whether a composite operation was running
     *
     * @var bool[]
     */
    private $triggerCalls = [];

    /**
     * @var int
     */
    private $idSite;

    /**
     * @var string
     */
    private $idContainer;

    public function setUp(): void
    {
        parent::setUp();

        $this->idSite = Fixture::createWebsite('2018-01-01 00:00:00');
        $this->idContainer = $this->createDefaultContainer();
        $this->triggerCalls = [];
    }

    public function testACallMadeDirectlyIsNotPartOfACompositeOperation()
    {
        Request::processRequest('TagManager.addContainerTrigger', $this->getTriggerParameters());

        $this->assertSame([false], $this->triggerCalls);
    }

    public function testACallMadeInsideABulkRequestIsNotPartOfACompositeOperation()
    {
        $this->runInBulkRequest('TagManager.addContainerTrigger', $this->getTriggerParameters());

        $this->assertSame([false], $this->triggerCalls);
    }

    public function testTheCallsThatCreateTheDefaultContainerArePartOfACompositeOperation()
    {
        $this->createDefaultContainer();

        $this->assertCallsWerePartOfACompositeOperation();
    }

    public function testTheCallsThatCreateTheDefaultContainerInsideABulkRequestArePartOfACompositeOperation()
    {
        $this->deleteContainers();
        $this->runInBulkRequest('TagManager.createDefaultContainerForSite', ['idSite' => $this->idSite]);

        $this->assertCallsWerePartOfACompositeOperation();
    }

    public function testTheCallsOfAnImportArePartOfACompositeOperation()
    {
        $export = Request::processRequest('TagManager.exportContainerVersion', [
            'idSite' => $this->idSite,
            'idContainer' => $this->idContainer,
        ]);

        Request::processRequest('TagManager.importContainerVersion', [
            'exportedContainerVersion' => json_encode($export),
            'idSite' => $this->idSite,
            'idContainer' => $this->idContainer,
        ]);

        $this->assertCallsWerePartOfACompositeOperation();
    }

    private function assertCallsWerePartOfACompositeOperation(): void
    {
        $this->assertNotEmpty($this->triggerCalls);
        $this->assertNotContains(false, $this->triggerCalls);
        $this->assertFalse(CompositeOperation::isRunning());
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

    private function getTriggerParameters(): array
    {
        $container = Request::processRequest('TagManager.getContainer', ['idSite' => $this->idSite, 'idContainer' => $this->idContainer]);

        return [
            'idSite' => $this->idSite,
            'idContainer' => $this->idContainer,
            'idContainerVersion' => $container['draft']['idcontainerversion'],
            'type' => PageViewTrigger::ID,
            'name' => 'a trigger',
        ];
    }

    private function runInBulkRequest(string $method, array $parameters): void
    {
        $url = http_build_query(['method' => $method] + $parameters);

        Request::processRequest('API.getBulkRequest', ['urls' => [$url]]);
    }

    public function provideContainerConfig()
    {
        $recordTriggerCall = DI::value(function () {
            $this->triggerCalls[] = CompositeOperation::isRunning();
        });

        return [
            'Piwik\Access' => new FakeAccess(),
            'observers.global' => DI::add([
                ['API.TagManager.addContainerTrigger.end', $recordTriggerCall],
                ['API.TagManager.deleteContainerTrigger.end', $recordTriggerCall],
            ]),
        ];
    }

    protected static function configureFixture($fixture)
    {
        parent::configureFixture($fixture);
        $fixture->createSuperUser = true;
    }
}
