<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration\Model;

use Piwik\Container\StaticContainer;
use Piwik\NoAccessException;
use Piwik\Piwik;
use Piwik\Exception\UnexpectedWebsiteFoundException;
use Piwik\Plugins\TagManager\Access\Capability\UseCustomTemplates;
use Piwik\Plugins\TagManager\Context\WebContext;
use Piwik\Plugins\TagManager\Dao\TagsDao;
use Piwik\Plugins\TagManager\Dao\TriggersDao;
use Piwik\Plugins\TagManager\Dao\VariablesDao;
use Piwik\Plugins\TagManager\Input\Name;
use Piwik\Plugins\TagManager\Model\Comparison;
use Piwik\Plugins\TagManager\Model\Container;
use Piwik\Plugins\TagManager\Model\Tag;
use Piwik\Plugins\TagManager\Model\Trigger;
use Piwik\Plugins\TagManager\Model\Variable;
use Piwik\Plugins\TagManager\TagManager;
use Piwik\Plugins\TagManager\Template\Tag\CustomHtmlTag;
use Piwik\Plugins\TagManager\Template\Tag\MatomoTag;
use Piwik\Plugins\TagManager\Template\Trigger\CustomEventTrigger;
use Piwik\Plugins\TagManager\Template\Trigger\WindowLoadedTrigger;
use Piwik\Plugins\TagManager\Template\Variable\CustomJsFunctionVariable;
use Piwik\Plugins\TagManager\Template\Variable\DataLayerVariable;
use Piwik\Plugins\TagManager\Template\Variable\PreConfigured\ErrorUrlVariable;
use Piwik\Plugins\TagManager\Template\Variable\ReferrerUrlVariable;
use Piwik\Plugins\TagManager\tests\Framework\Mock\FakeAccessTagManager;
use Piwik\Plugins\TagManager\tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;

/**
 * @group TagManager
 * @group VariableTest
 * @group Variable
 * @group Plugins
 */
class VariableTest extends IntegrationTestCase
{
    private $now = '2018-01-01 02:03:04';

    /**
     * @var int
     */
    private $idSite;
    private $idSite2;

    private $idVariable1;

    private $containerVersion1 = 5;
    private $containerVersion2 = 6;

    /**
     * @var VariablesDao
     */
    private $dao;

    /**
     * @var Variable
     */
    private $model;

    /**
     * @var Tag
     */
    private $tagModel;

    public function setUp(): void
    {
        parent::setUp();
        FakeAccess::clearAccess(true);

        TagManager::$enableAutoContainerCreation = false;
        $this->idSite = Fixture::createWebsite('2014-03-04 05:06:07');
        $this->idSite2 = Fixture::createWebsite('2014-03-04 05:06:07');

        $this->dao = StaticContainer::get('Piwik\Plugins\TagManager\Dao\VariablesDao');
        $this->model = StaticContainer::get('Piwik\Plugins\TagManager\Model\Variable');
        $this->model->setCurrentDateTime($this->now);

        $this->idVariable1 = $this->addContainerVariable($this->idSite, $this->containerVersion1, null, 'InitialVariable1', ['dataLayerName' => 'myVariable'], '');

        $this->tagModel = StaticContainer::get('Piwik\Plugins\TagManager\Model\Tag');
        $this->tagModel->setCurrentDateTime($this->now);
    }

    public function tearDown(): void
    {
        FakeAccess::clearAccess(true);
        TagManager::$enableAutoContainerCreation = true;
        parent::tearDown();
    }

    public function provideContainerConfig()
    {
        return [
            'Piwik\Access' => new FakeAccessTagManager(),
        ];
    }

    public function testAddContainerVariableInvalidSite()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('idSite: An unexpected website was found');

        $this->addContainerVariable($idSite = 999, $this->containerVersion1);
    }

    public function testAddContainerVariableInvalidName()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Name: The value contains');

        $this->addContainerVariable($this->idSite, $this->containerVersion1, $type = null, str_pad('4', Name::MAX_LENGTH + 1));
    }

    public function testAddContainerVariableInvalidDefaultValue()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The default value needs to be empty, a string');

        $this->addContainerVariable($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['dataLayerName' => ''], ['foobar'], []);
    }

    public function testAddContainerVariableMissingParameter()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Data Layer Variable Name: A value needs to be provided.');

        $this->addContainerVariable($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['dataLayerName' => ''], '', []);
    }

    public function testAddContainerVariableInvalidParameter()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Data Layer Variable Name: A value needs to be provided.');

        $this->addContainerVariable($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['dataLayerName' => ''], '', []);
    }

    public function testAddContainerVariableInvalidLookupTable()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Lookup Table: Missing value for array key "comparison"');

        $lookupTable = [['match_value' => 'five']];
        $this->addContainerVariable($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['dataLayerName' => '<div></div>'], '', $lookupTable);
    }

    public function testAddContainerVariableInvalidLookupTable2()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Lookup Table: The comparison "foobarbaz" is not supported');

        $lookupTable = [
            ['match_value' => 'inval', 'comparison' => 'foobarbaz', 'out_value' => 'foobarout'],
        ];
        $this->addContainerVariable($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['dataLayerName' => '<div></div>'], '', $lookupTable);
    }

    public function testAddContainerVariableInvalidType()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The variable "inValiDType" is not supported');

        $lookupTable = [];
        $this->addContainerVariable($this->idSite, $this->containerVersion1, 'inValiDType', 'MyName', $parameters = ['dataLayerName' => '<div></div>'], '', $lookupTable);
    }

    public function testAddContainerVariableSuccessMinimal()
    {
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, DataLayerVariable::ID, 'MyName', $parameters = ['dataLayerName' => 'fooBar'], '', []);
        $this->assertSame(2, $idVariable);

        $variable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $idVariable);

        $expected =  [
            'idvariable' => 2,
            'idcontainerversion' => 5,
            'idsite' => 1,
            'type' => DataLayerVariable::ID,
            'name' => 'MyName',
            'description' => '',
            'status' => 'active',
            'parameters' =>
                 [
                    'dataLayerName' => 'fooBar',
                ],
            'lookup_table' =>  [],
            'default_value' => '',
            'created_date' => '2018-01-01 02:03:04',
            'updated_date' => '2018-01-01 02:03:04',
            'created_date_pretty' => 'Jan 1, 2018 02:03:04',
            'updated_date_pretty' => 'Jan 1, 2018 02:03:04',
            'typeMetadata' => [
                'id' => 'DataLayer',
                'name' => 'Data-Layer',
                'description' => 'Reads a custom value from the Data-Layer.',
                'category' => 'Page Variables',
                'icon' => 'plugins/TagManager/images/defaultIcon.svg',
                'help' => 'Using this variable you can access any value that is stored within the dataLayer. You can also push values to the dataLayer yourself and access them this way afterwards.',
                'order' => 9999,
                'contexts' => ['web'],
                'hasAdvancedSettings' => true,
                'isCustomTemplate' => false,
                'parameters' =>  [
                   [
                        'name' => 'dataLayerName',
                        'title' => 'Data Layer Variable Name',
                        'value' => 'fooBar',
                        'defaultValue' => '',
                        'type' => 'string',
                        'uiControl' => 'text',
                        'uiControlAttributes' => [
                            'placeholder' => 'e.g. object1.myPropertyOfObject1'
                        ],
                        'availableValues' => null,
                        'description' => 'The name of any variable that is stored within the dataLayer. In case you want to access the value of a nested object, you can access the value of an object by separating each property by a dot, for example "object1.myPropertyOfObject1".',
                        'inlineHelp' => null,
                        'introduction' => null,
                        'condition' => null,
                        'fullWidth' => false,
                    ]
                ]
            ]
        ];
        $this->assertSame($expected, $variable);
    }

    public function testAddContainerVariableSuccessFull()
    {
        $description = 'Test description for MyName variable';
        $lookupTable = [
            ['match_value' => 'inval', 'comparison' => Comparison::ID_EQUALS, 'out_value' => 'errorfoo'],
            ['match_value' => 'foobar', 'comparison' => Comparison::ID_CONTAINS, 'out_value' => 'barbaz'],
        ];
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, DataLayerVariable::ID, 'MyName', $parameters = ['dataLayerName' => 'fooBar'], 'myDefault', $lookupTable, $description);
        $this->assertSame(2, $idVariable);

        $variable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $idVariable);

        $expected =  [
            'idvariable' => $idVariable,
            'idcontainerversion' => 5,
            'idsite' => 1,
            'type' => DataLayerVariable::ID,
            'name' => 'MyName',
            'description' => $description,
            'status' => 'active',
            'parameters' =>
                 [
                    'dataLayerName' => 'fooBar',
                ],
            'lookup_table' => $lookupTable,
            'default_value' => 'myDefault',
            'created_date' => '2018-01-01 02:03:04',
            'updated_date' => '2018-01-01 02:03:04',
            'created_date_pretty' => 'Jan 1, 2018 02:03:04',
            'updated_date_pretty' => 'Jan 1, 2018 02:03:04',
            'typeMetadata' => [
                'id' => 'DataLayer',
                'name' => 'Data-Layer',
                'description' => 'Reads a custom value from the Data-Layer.',
                'category' => 'Page Variables',
                'icon' => 'plugins/TagManager/images/defaultIcon.svg',
                'help' => 'Using this variable you can access any value that is stored within the dataLayer. You can also push values to the dataLayer yourself and access them this way afterwards.',
                'order' => 9999,
                'contexts' => ['web'],
                'hasAdvancedSettings' => true,
                'isCustomTemplate' => false,
                'parameters' =>  [
                    [
                        'name' => 'dataLayerName',
                        'title' => 'Data Layer Variable Name',
                        'value' => 'fooBar',
                        'defaultValue' => '',
                        'type' => 'string',
                        'uiControl' => 'text',
                        'uiControlAttributes' => [
                            'placeholder' => 'e.g. object1.myPropertyOfObject1'
                        ],
                        'availableValues' => null,
                        'description' => 'The name of any variable that is stored within the dataLayer. In case you want to access the value of a nested object, you can access the value of an object by separating each property by a dot, for example "object1.myPropertyOfObject1".',
                        'inlineHelp' => null,
                        'introduction' => null,
                        'condition' => null,
                        'fullWidth' => false,
                    ]
                ]
            ]
        ];
        $this->assertSame($expected, $variable);
    }

    public function testUpdateContainerVariableInvalidSite()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('idSite: An unexpected website was found');

        $this->updateContainerVariable($idSite = 999, $this->containerVersion1, $this->idVariable1);
    }

    public function testUpdateContainerVariableInvalidName()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Name: The value contains');

        $this->updateContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1, str_pad('4', Name::MAX_LENGTH + 1));
    }

    public function testUpdateContainerVariableMissingParameter()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Data Layer Variable Name: A value needs to be provided.');

        $this->updateContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1, 'MyName', $parameters = [], '', []);
    }

    public function testUpdateContainerVariableInvalidParameter()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Data Layer Variable Name: A value needs to be provided.');

        $this->updateContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1, 'MyName', $parameters = ['dataLayerName' => ''], '', []);
    }

    public function testUpdateContainerVariableInvalidCondition()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Lookup Table: Missing value for array key "comparison"');

        $conditions = [['match_value' => 'five']];
        $this->updateContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1, 'MyName', $parameters = ['dataLayerName' => '<div></div>'], '', $conditions);
    }

    public function testUpdateContainerVariableInvalidCondition2()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Lookup Table: The comparison "inValId"');

        $lookupTable = [
            ['match_value' => 'inval', 'comparison' => 'inValId', 'out_value' => 'outva'],
        ];
        $this->addContainerVariable($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['dataLayerName' => '<div></div>'], '', $lookupTable);
    }

    public function testUpdateContainerVariableSuccess()
    {
        $description = 'Test updated description of MyUpdatedName variable';
        $lookupTable = [
            ['match_value' => ErrorUrlVariable::ID, 'comparison' => Comparison::ID_EQUALS, 'out_value' => 'errouprfoo'],
            ['match_value' => ErrorUrlVariable::ID, 'comparison' => Comparison::ID_CONTAINS, 'out_value' => 'bauprbaz'],
        ];

        $this->model->setCurrentDateTime('2018-02-01 05:06:07');
        $this->updateContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1, 'MyUpdatedName', $parameters = ['dataLayerName' => 'updatedVariable'], '', $lookupTable, $description);

        $variable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1);

        $expected =  [
            'idvariable' => $this->idVariable1,
            'idcontainerversion' => 5,
            'idsite' => 1,
            'type' => 'DataLayer',
            'name' => 'MyUpdatedName',
            'description' => $description,
            'status' => 'active',
            'parameters' =>
                 [
                    'dataLayerName' => 'updatedVariable'
                ],
            'lookup_table' => $lookupTable,
            'default_value' => '',
            'created_date' => '2018-01-01 02:03:04',
            'updated_date' => '2018-02-01 05:06:07',
            'created_date_pretty' => 'Jan 1, 2018 02:03:04',
            'updated_date_pretty' => 'Feb 1, 2018 05:06:07',
            'typeMetadata' => [
                'id' => 'DataLayer',
                'name' => 'Data-Layer',
                'description' => 'Reads a custom value from the Data-Layer.',
                'category' => 'Page Variables',
                'icon' => 'plugins/TagManager/images/defaultIcon.svg',
                'help' => 'Using this variable you can access any value that is stored within the dataLayer. You can also push values to the dataLayer yourself and access them this way afterwards.',
                'order' => 9999,
                'contexts' => ['web'],
                'hasAdvancedSettings' => true,
                'isCustomTemplate' => false,
                'parameters' =>  [
                    [
                        'name' => 'dataLayerName',
                        'title' => 'Data Layer Variable Name',
                        'value' => 'updatedVariable',
                        'defaultValue' => '',
                        'type' => 'string',
                        'uiControl' => 'text',
                        'uiControlAttributes' => [
                            'placeholder' => 'e.g. object1.myPropertyOfObject1'
                        ],
                        'availableValues' => null,
                        'description' => 'The name of any variable that is stored within the dataLayer. In case you want to access the value of a nested object, you can access the value of an object by separating each property by a dot, for example "object1.myPropertyOfObject1".',
                        'inlineHelp' => null,
                        'introduction' => null,
                        'condition' => null,
                        'fullWidth' => false,
                    ]
                ]
            ]
        ];
        $this->assertSame($expected, $variable);
    }

    public function testUpdateContainerVariableNameReferences()
    {
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, DataLayerVariable::ID, 'MyName', $parameters = ['dataLayerName' => 'fooBar'], 'myDefault');
        $this->assertSame(2, $idVariable);

        $variable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $idVariable);

        $trigger = StaticContainer::get('Piwik\Plugins\TagManager\Model\Trigger');
        $idTrigger1 = $trigger->addContainerTrigger($this->idSite, $this->containerVersion1, WindowLoadedTrigger::ID, 'MyTrigger1', [], []);
        $this->assertSame(1, $idTrigger1);
        $tagParameters = ['matomoConfig' => "{{{$variable['name']}}}", 'trackingType' => 'pageview'];
        $idTag1 = $this->tagModel->addContainerTag($this->idSite, $this->containerVersion1, MatomoTag::ID, 'Tag1Name', $tagParameters, [$idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 0, 9999, $this->now, $this->now);
        $this->assertSame(1, $idTag1);
        $idTag2 = $this->tagModel->addContainerTag($this->idSite, $this->containerVersion1, MatomoTag::ID, 'Tag2Name', $tagParameters, [$idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 0, 9999, $this->now, $this->now);
        $this->assertSame(2, $idTag2);

        $newVariableName = 'NewVariableName';
        $this->updateContainerVariable($this->idSite, $this->containerVersion1, $idVariable, $newVariableName, ['dataLayerName' => 'updatedVariable']);

        $tag1 = $this->tagModel->getContainerTag($this->idSite, $this->containerVersion1, $idTag1);
        $this->assertSame("{{{$newVariableName}}}", $tag1['parameters']['matomoConfig']);
        $tag2 = $this->tagModel->getContainerTag($this->idSite, $this->containerVersion1, $idTag2);
        $this->assertSame("{{{$newVariableName}}}", $tag2['parameters']['matomoConfig']);
    }

    public function testUpdateContainerVariableNameReferencesInCustomJsVariable()
    {
        $variableParams = ['jsFunction' => 'function () { return 12345; }'];
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, CustomJsFunctionVariable::ID, 'TestVariable', $variableParams);
        $this->assertSame(2, $idVariable);

        $idReferencingVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, CustomJsFunctionVariable::ID, 'ReferencingTestVariable', $parameters = ['jsFunction' => 'function () { return {{TestVariable}}; }']);
        $this->assertSame(3, $idReferencingVariable);

        $newVariableName = 'NewVariableName';
        $this->updateContainerVariable($this->idSite, $this->containerVersion1, $idVariable, $newVariableName, $variableParams);

        $variable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $idVariable);
        $this->assertNotEmpty($variable['parameters']['jsFunction']);
        $this->assertSame($variableParams['jsFunction'], $variable['parameters']['jsFunction']);
        $referencingVariable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $idReferencingVariable);
        $this->assertSame('function () { return {{NewVariableName}}; }', $referencingVariable['parameters']['jsFunction']);
    }

    public function testListVariableNamesInParameters()
    {
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, DataLayerVariable::ID, 'MyName', $parameters = ['dataLayerName' => 'fooBar'], 'myDefault');
        $this->assertSame(2, $idVariable);

        $variable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $idVariable);

        $trigger = StaticContainer::get('Piwik\Plugins\TagManager\Model\Trigger');
        $idTrigger1 = $trigger->addContainerTrigger($this->idSite, $this->containerVersion1, WindowLoadedTrigger::ID, 'MyTrigger1', [], []);
        $this->assertSame(1, $idTrigger1);
        $tagParameters = ['matomoConfig' => "{{{$variable['name']}}}", 'trackingType' => 'pageview'];
        $idTag = $this->tagModel->addContainerTag($this->idSite, $this->containerVersion1, MatomoTag::ID, 'Tag1Name', $tagParameters, [$idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 0, 9999, $this->now, $this->now);
        $this->assertSame(1, $idTag);

        $tag = $this->tagModel->getContainerTag($this->idSite, $this->containerVersion1, $idTag);
        $variableList = $this->model->listVariableNamesInParameters($tag);
        $this->assertCount(1, $variableList);
        $this->assertSame([$variable['name']], $variableList);
    }

    /**
     * @dataProvider getListVariableNamesInParametersInCustomJsVariableTestData
     * @param string $functionString
     * @param array $expectedList
     * @return void
     */
    public function testListVariableNamesInParametersInCustomJsVariable(string $functionString, array $expectedList)
    {
        $variableParams = ['jsFunction' => $functionString];
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, CustomJsFunctionVariable::ID, 'TestVariable', $variableParams);
        $this->assertSame(2, $idVariable);

        $variable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $idVariable);
        $variableList = $this->model->listVariableNamesInParameters($variable);
        $this->assertSame($expectedList, $variableList);
    }

    public function getListVariableNamesInParametersInCustomJsVariableTestData()
    {
        return [
            ['function () { return 12345; }', []],
            ['function () { return {{TestVariable}}; }', ['TestVariable']],
            ['function () { return {{TestVariable}} {{AnotherTestVariable}}; }', ['TestVariable', 'AnotherTestVariable']],
            ['function () { return {{TestVariable}} {{AnotherTestVariable}} {{ThirdTestVariable}}; }', ['TestVariable', 'AnotherTestVariable', 'ThirdTestVariable']],
            ['function () { return {{TestVariable}} {{AnotherTestVariable}} {{ThirdTestVariable}} {{TestVariable}} {{AnotherTestVariable}}; }', ['TestVariable', 'AnotherTestVariable', 'ThirdTestVariable']],
        ];
    }

    public function testGetContainer()
    {
        // no need to create new test for this
        $this->testAddContainerVariableSuccessFull();
        $this->testUpdateContainerVariableSuccess();
    }

    public function testGetContainerDoesNotExist()
    {
        $this->assertFalse($this->model->getContainerVariable(999, $this->containerVersion1, $this->idVariable1));
        $this->assertFalse($this->model->getContainerVariable($this->idSite, 9999, $this->idVariable1));
        $this->assertFalse($this->model->getContainerVariable($this->idSite, $this->containerVersion1, 9999));
        // make sure when all params correct we do find the variable
        $this->assertNotEmpty($this->model->getContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1));
    }

    public function testGetContainerDoesNotReturnDeletedVariable()
    {
        $this->assertNotEmpty($this->model->getContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1));
        $this->model->deleteContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1);
        $this->assertFalse($this->model->getContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1));
    }

    public function testGetContainerWhenRelatedTypeNoLongerExistsIgnoredTypeMetadata()
    {
        $this->dao->updateVariableColumns($this->idSite, $this->containerVersion1, $this->idVariable1, ['type' => 'Foo']);
        $variable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1);

        $this->assertSame([
            'idvariable' => 1,
            'idcontainerversion' => 5,
            'idsite' => 1,
            'type' => 'Foo',
            'name' => 'InitialVariable1',
            'description' => '',
            'status' => 'active',
            'parameters' =>  ['dataLayerName' => 'myVariable'],
            'lookup_table' =>  [],
            'default_value' => '',
            'created_date' => '2018-01-01 02:03:04',
            'updated_date' => '2018-01-01 02:03:04',
            'created_date_pretty' => 'Jan 1, 2018 02:03:04',
            'updated_date_pretty' => 'Jan 1, 2018 02:03:04',
            'typeMetadata' => null,
        ], $variable);
    }

    public function testGetContainerVariablesNoVariableMatches()
    {
        $this->assertSame([], $this->model->getContainerVariables(999, $this->containerVersion1));
        $this->assertSame([], $this->model->getContainerVariables($this->idSite, 999));

        // make sure with correct params we do get a result
        $this->assertNotEmpty($this->model->getContainerVariables($this->idSite, $this->containerVersion1));
    }

    public function testGetContainerVariablesDoesNotReturnDeleted()
    {
        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $this->containerVersion1));
        $this->model->deleteContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1);
        $this->assertSame([], $this->model->getContainerVariables($this->idSite, $this->containerVersion1));
    }

    public function testGetContainerVariablesOnlyReturnsContainersForThatSiteAndVersion()
    {
        $this->addContainerVariable($this->idSite, $this->containerVersion1, ReferrerUrlVariable::ID, 'v1', []);
        $this->addContainerVariable($this->idSite, $this->containerVersion1, ReferrerUrlVariable::ID, 'v2', []);
        $this->addContainerVariable($this->idSite2, $this->containerVersion1, ReferrerUrlVariable::ID, 'v2', []);
        $this->addContainerVariable($this->idSite2, $this->containerVersion1, ReferrerUrlVariable::ID, 'v3', []);
        $this->addContainerVariable($this->idSite, $this->containerVersion2, ReferrerUrlVariable::ID, 'v4', []);

        $this->assertCount(3, $this->model->getContainerVariables($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerVariables($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $this->containerVersion2));
        $this->assertCount(0, $this->model->getContainerVariables($this->idSite2, $this->containerVersion2));
        $this->assertSame([], $this->model->getContainerVariables($this->idSite2, $this->containerVersion2));
    }

    public function testGetContainerVariablesFormatsValues()
    {
        $this->addContainerVariable($this->idSite, $this->containerVersion1, ReferrerUrlVariable::ID, 'v1', []);
        $variables = $this->model->getContainerVariables($this->idSite, $this->containerVersion1);

        $this->assertCount(2, $variables);
        foreach ($variables as $variable) {
            $this->assertNotEmpty($variable['typeMetadata']);
        }
    }

    public function testDeleteContainerVariableWhenOtherEntitiesHaveUnavailableTypes()
    {
        // types that are not available, eg because the plugin providing them is no longer active
        $tagsDao = StaticContainer::get(TagsDao::class);
        $tagsDao->createTag($this->idSite, $this->containerVersion1, 'NotAvailableTag', 'UnavailableTag', ['foo' => 'bar'], [], [], 'unlimited', 0, 999, null, null, $this->now);
        $triggersDao = StaticContainer::get(TriggersDao::class);
        $triggersDao->createTrigger($this->idSite, $this->containerVersion1, 'NotAvailableTrigger', 'UnavailableTrigger', [], [], $this->now);
        $idVariable = $this->dao->createVariable($this->idSite, $this->containerVersion1, 'NotAvailableVariable', 'UnavailableVariable', [], null, [], $this->now);

        $this->model->deleteContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1);
        $this->model->deleteContainerVariable($this->idSite, $this->containerVersion1, $idVariable);

        $this->assertSame([], $this->model->getContainerVariables($this->idSite, $this->containerVersion1));
    }

    public function testDeleteContainerVariableReferencedByEntitiesWithUnavailableTypes()
    {
        // without the type we cannot tell which parameters accept variables, so all of them count as references
        $tagsDao = StaticContainer::get(TagsDao::class);
        $idTag = $tagsDao->createTag($this->idSite, $this->containerVersion1, 'NotAvailableTag', 'UnavailableTag', ['foo' => '{{InitialVariable1}}'], [], [], 'unlimited', 0, 999, null, null, $this->now);
        $triggersDao = StaticContainer::get(TriggersDao::class);
        $idTrigger = $triggersDao->createTrigger($this->idSite, $this->containerVersion1, 'NotAvailableTrigger', 'UnavailableTrigger', ['bar' => 'a {{InitialVariable1}}'], [], $this->now);
        $idVariable = $this->dao->createVariable($this->idSite, $this->containerVersion1, 'NotAvailableVariable', 'UnavailableVariable', ['baz' => '{{InitialVariable1}}'], null, [], $this->now);

        $references = $this->model->getContainerVariableReferences($this->idSite, $this->containerVersion1, $this->idVariable1);
        $this->assertEquals([
            ['referenceId' => $idTag, 'referenceType' => 'tag', 'referenceTypeName' => 'Tag', 'referenceName' => 'UnavailableTag'],
            ['referenceId' => $idTrigger, 'referenceType' => 'trigger', 'referenceTypeName' => 'Trigger', 'referenceName' => 'UnavailableTrigger'],
            ['referenceId' => $idVariable, 'referenceType' => 'variable', 'referenceTypeName' => 'Variable', 'referenceName' => 'UnavailableVariable'],
        ], $references);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('This variable is in use elsewhere and cannot be deleted.');
        $this->model->deleteContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1);
    }

    public function testUpdateContainerVariableNameReferencesInEntitiesWithUnavailableTypes()
    {
        $tagsDao = StaticContainer::get(TagsDao::class);
        $idTag = $tagsDao->createTag($this->idSite, $this->containerVersion1, 'NotAvailableTag', 'UnavailableTag', ['foo' => '{{InitialVariable1}}', 'other' => 'kept'], [], [], 'unlimited', 0, 999, null, null, $this->now);
        $triggersDao = StaticContainer::get(TriggersDao::class);
        $idTrigger = $triggersDao->createTrigger($this->idSite, $this->containerVersion1, 'NotAvailableTrigger', 'UnavailableTrigger', ['bar' => 'a {{InitialVariable1}}'], [
            ['actual' => 'InitialVariable1', 'comparison' => 'equals', 'expected' => 'x'],
        ], $this->now);
        $idVariable = $this->dao->createVariable($this->idSite, $this->containerVersion1, 'NotAvailableVariable', 'UnavailableVariable', ['baz' => '{{InitialVariable1}}'], null, [], $this->now);

        $this->updateContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1, 'RenamedVariable', ['dataLayerName' => 'myVariable']);

        $tag = $tagsDao->getContainerTag($this->idSite, $this->containerVersion1, $idTag);
        $this->assertSame(['foo' => '{{RenamedVariable}}', 'other' => 'kept'], $tag['parameters']);
        $trigger = $triggersDao->getContainerTrigger($this->idSite, $this->containerVersion1, $idTrigger);
        $this->assertSame(['bar' => 'a {{RenamedVariable}}'], $trigger['parameters']);
        $this->assertSame('RenamedVariable', $trigger['conditions'][0]['actual']);
        $variable = $this->dao->getContainerVariable($this->idSite, $this->containerVersion1, $idVariable);
        $this->assertSame(['baz' => '{{RenamedVariable}}'], $variable['parameters']);
    }

    public function testDeleteContainerVariable()
    {
        $this->addContainerVariable($this->idSite, $this->containerVersion1, ReferrerUrlVariable::ID, 'v1', []);
        $idVariable3 = $this->addContainerVariable($this->idSite, $this->containerVersion1, ReferrerUrlVariable::ID, 'v2', []);
        $this->addContainerVariable($this->idSite2, $this->containerVersion1, ReferrerUrlVariable::ID, 'v2', []);
        $this->addContainerVariable($this->idSite2, $this->containerVersion1, ReferrerUrlVariable::ID, 'v3', []);
        $this->addContainerVariable($this->idSite, $this->containerVersion2, ReferrerUrlVariable::ID, 'v4', []);

        $this->model->setCurrentDateTime('2019-03-04 03:03:03');

        $this->assertCount(3, $this->model->getContainerVariables($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerVariables($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $this->containerVersion2));
        $this->assertCount(0, $this->model->getContainerVariables($this->idSite2, $this->containerVersion2));

        // deletes nothing when no match
        $this->model->deleteContainerVariable($this->idSite, $this->containerVersion1, 9999);
        $this->model->deleteContainerVariable($this->idSite, 9999, $idVariable3);

        // an unknown site is rejected rather than silently ignored
        try {
            $this->model->deleteContainerVariable(9999, $this->containerVersion1, $idVariable3);
            $this->fail('Expected an exception when the site does not exist');
        } catch (UnexpectedWebsiteFoundException $e) {
            // expected
        }

        $this->assertCount(3, $this->model->getContainerVariables($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerVariables($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $this->containerVersion2));
        $this->assertCount(0, $this->model->getContainerVariables($this->idSite2, $this->containerVersion2));

        $this->model->deleteContainerVariable($this->idSite, $this->containerVersion1, $idVariable3);

        // removes correct one
        $this->assertCount(2, $this->model->getContainerVariables($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerVariables($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $this->containerVersion2));

        // sets updated date etc
        $variables = $this->dao->getAllVariables();
        $count = 0;
        foreach ($variables as $variable) {
            if ($variable['idvariable'] === $idVariable3) {
                $count++;
                $this->assertSame(VariablesDao::STATUS_DELETED, $variable['status']);
                $this->assertSame('2019-03-04 03:03:03', $variable['deleted_date']);
            } else {
                $this->assertNotSame(VariablesDao::STATUS_DELETED, $variable['status']);
                $this->assertEmpty($variable['deleted_date']);
            }
        }
        // make sure above assertion was executed
        $this->assertSame(1, $count);
    }

    public function testDeleteContainerVariableReferencedByVariable()
    {
        $variableParams = ['jsFunction' => 'function () { return 12345; }'];
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, CustomJsFunctionVariable::ID, 'TestVariable', $variableParams);
        $this->assertSame(2, $idVariable);

        $idReferencingVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, CustomJsFunctionVariable::ID, 'ReferencingTestVariable', $parameters = ['jsFunction' => 'function () { return {{TestVariable}}; }']);
        $this->assertSame(3, $idReferencingVariable);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(Piwik::translate('TagManager_ErrorDeleteReferencedVariable'));
        $this->model->deleteContainerVariable($this->idSite, $this->containerVersion1, $idVariable);
    }

    public function testGetVariableReferencesFromVariable()
    {
        $variableParams = ['jsFunction' => 'function () { return 12345; }'];
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, CustomJsFunctionVariable::ID, 'TestVariable', $variableParams);
        $this->assertSame(2, $idVariable);

        $idReferencingVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, CustomJsFunctionVariable::ID, 'ReferencingTestVariable', $parameters = ['jsFunction' => 'function () { return {{TestVariable}}; }']);
        $this->assertSame(3, $idReferencingVariable);

        $result = $this->model->getContainerVariableReferences($this->idSite, $this->containerVersion1, $idVariable);
        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertSame([
            [
                'referenceId' => $idReferencingVariable,
                'referenceType' => 'variable',
                'referenceTypeName' => 'Variable',
                'referenceName' => 'ReferencingTestVariable',
            ]
        ], $result);
    }

    public function testGetVariableReferencesListsEachReferencingItemOnce()
    {
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, CustomJsFunctionVariable::ID, 'TestVariable', ['jsFunction' => 'function () { return 12345; }']);

        $trigger = StaticContainer::get(Trigger::class);
        $idTrigger = $trigger->addContainerTrigger($this->idSite, $this->containerVersion1, WindowLoadedTrigger::ID, 'TwoConditionsTrigger', [], [
            ['actual' => 'TestVariable', 'comparison' => Comparison::ID_EQUALS, 'expected' => 'foo'],
            ['actual' => 'TestVariable', 'comparison' => Comparison::ID_CONTAINS, 'expected' => 'bar'],
        ]);

        $idTag = $this->tagModel->addContainerTag($this->idSite, $this->containerVersion1, 'Shareaholic', 'TwoParametersTag', [
            'shareaholicSiteId' => '{{TestVariable}}',
            'shareaholicInPageApp' => 'share_buttons',
            'shareaholicAppId' => '{{TestVariable}}',
            'shareaholicParentSelector' => '.share',
        ], [$idTrigger], [], Tag::FIRE_LIMIT_UNLIMITED, 0, 9999, $this->now, $this->now);

        $result = $this->model->getContainerVariableReferences($this->idSite, $this->containerVersion1, $idVariable);
        $this->assertSame([
            ['tag', $idTag],
            ['trigger', $idTrigger],
        ], array_map(function ($reference) {
            return [$reference['referenceType'], $reference['referenceId']];
        }, $result));
    }

    public function testGetVariableReferencesWhenNoReferences()
    {
        // we test the references apart from this via API in system tests
        $this->assertSame([], $this->model->getContainerVariableReferences($this->idSite, $this->containerVersion1, $this->idVariable1));
    }

    public function testCopyReferencedVariables()
    {
        $variable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1);
        $variableName = $variable['name'];
        $trigger = StaticContainer::get(Trigger::class);
        $idTrigger1 = $trigger->addContainerTrigger($this->idSite, $this->containerVersion1, WindowLoadedTrigger::ID, 'MyTrigger1', [], []);
        $tagModel = StaticContainer::get(Tag::class);
        $idTag = $tagModel->addContainerTag($this->idSite, $this->containerVersion1, CustomHtmlTag::ID, 'TagReferencingVariable', ['customHtml' => '<h2>Hello  {{' . $variableName . '}}</h2>'], [$idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 0, 9999, $this->now, $this->now);
        $initialTag = $tagModel->getContainerTag($this->idSite, $this->containerVersion1, $idTag);
        $tag = $tagModel->getContainerTag($this->idSite, $this->containerVersion1, $idTag);

        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $this->containerVersion1), 'There should be one variable.');

        $this->model->copyReferencedVariables($tag, $this->idSite, $this->containerVersion1);

        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $this->containerVersion1), 'There should be one variable.');
        $this->assertEquals($initialTag, $tag, 'The tag should still be the same');
    }

    public function testCopyReferencedVariablesToDifferentContainer()
    {
        $variable = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1);
        $variableName = $variable['name'];
        $trigger = StaticContainer::get(Trigger::class);
        $idTrigger1 = $trigger->addContainerTrigger($this->idSite, $this->containerVersion1, WindowLoadedTrigger::ID, 'MyTrigger1', [], []);
        $tagModel = StaticContainer::get(Tag::class);
        $idTag = $tagModel->addContainerTag($this->idSite, $this->containerVersion1, CustomHtmlTag::ID, 'TagReferencingVariable', ['customHtml' => '<h2>Hello  {{' . $variableName . '}}</h2>'], [$idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 0, 9999, $this->now, $this->now);
        $initialTag = $tagModel->getContainerTag($this->idSite, $this->containerVersion1, $idTag);
        $tag = $tagModel->getContainerTag($this->idSite, $this->containerVersion1, $idTag);

        $this->assertCount(0, $this->model->getContainerVariables($this->idSite, $this->containerVersion2), 'There should be no variables yet.');

        $this->model->copyReferencedVariables($tag, $this->idSite, $this->containerVersion1, $this->idSite, $this->containerVersion2);
        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $this->containerVersion2), 'There should be one variable.');
        $this->assertEquals($initialTag, $tag, 'The tag should still be the same');

        // Test that running copy again doesn't result in another copy
        $this->model->copyReferencedVariables($tag, $this->idSite, $this->containerVersion1, $this->idSite, $this->containerVersion2);
        $this->assertEquals($initialTag, $tag, 'The tag should still be the same');
        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $this->containerVersion2), 'There should be one variable.');
    }

    public function testCopyReferencedVariablesToDifferentContainerCopiesAllVariableEnabledTextFields()
    {
        $idSecondVariable = $this->addContainerVariable(
            $this->idSite,
            $this->containerVersion1,
            null,
            'SecondVariable',
            ['dataLayerName' => 'secondVariable'],
            ''
        );

        $containerModel = StaticContainer::get(Container::class);
        $idContainer = $containerModel->addContainer($this->idSite, WebContext::ID, 'FooContainer', 'My description', 0, 0, 0);
        $container = $containerModel->getContainer($this->idSite, $idContainer);
        $idDestinationVersion = $container['draft']['idcontainerversion'];

        $this->addContainerVariable(
            $this->idSite,
            $idDestinationVersion,
            null,
            'InitialVariable1',
            ['dataLayerName' => 'alreadyExistsInDestination'],
            ''
        );

        $trigger = StaticContainer::get(Trigger::class);
        $idTrigger1 = $trigger->addContainerTrigger($this->idSite, $this->containerVersion1, WindowLoadedTrigger::ID, 'MyTrigger1', [], []);

        $idTag = $this->tagModel->addContainerTag(
            $this->idSite,
            $this->containerVersion1,
            MatomoTag::ID,
            'TagReferencingVariableTextFields',
            [
                'matomoConfig' => '{{InitialVariable1}}',
                'trackingType' => 'pageview',
                'documentTitle' => 'Title {{InitialVariable1}}',
                'customUrl' => 'https://example.test/{{SecondVariable}}',
            ],
            [$idTrigger1],
            [],
            Tag::FIRE_LIMIT_UNLIMITED,
            0,
            9999,
            $this->now,
            $this->now
        );

        $tag = $this->tagModel->getContainerTag($this->idSite, $this->containerVersion1, $idTag);

        $this->model->copyReferencedVariables($tag, $this->idSite, $this->containerVersion1, $this->idSite, $idDestinationVersion);

        $this->assertSame('Title {{InitialVariable1 (1)}}', $tag['parameters']['documentTitle']);
        $this->assertSame('https://example.test/{{SecondVariable}}', $tag['parameters']['customUrl']);
        $this->assertNotEmpty($this->model->findVariableByName($this->idSite, $idDestinationVersion, 'InitialVariable1 (1)'));
        $this->assertNotEmpty($this->model->findVariableByName($this->idSite, $idDestinationVersion, 'SecondVariable'));
        $this->assertSame($idSecondVariable, $this->model->findVariableByName($this->idSite, $this->containerVersion1, 'SecondVariable')['idvariable']);
    }

    public function testCopyReferencedVariablesToDifferentContainerLeavesANonScalarConditionActualUnchanged()
    {
        $idTrigger = StaticContainer::get(TriggersDao::class)->createTrigger($this->idSite, $this->containerVersion1, WindowLoadedTrigger::ID, 'StoredTrigger', [], [
            ['actual' => ['PageUrl'], 'comparison' => 'equals', 'expected' => '1'],
            ['actual' => 'InitialVariable1', 'comparison' => 'equals', 'expected' => '1'],
        ], $this->now);
        $trigger = StaticContainer::get(Trigger::class)->getContainerTrigger($this->idSite, $this->containerVersion1, $idTrigger);

        $this->model->copyReferencedVariables($trigger, $this->idSite, $this->containerVersion1, $this->idSite, $this->containerVersion2);

        $this->assertSame(['PageUrl'], $trigger['conditions'][0]['actual']);
        $this->assertSame('InitialVariable1', $trigger['conditions'][1]['actual']);
        $this->assertNotEmpty($this->model->findVariableByName($this->idSite, $this->containerVersion2, 'InitialVariable1'));
    }

    public function testCopyReferencedVariablesLeavesABooleanConditionActualUnchanged()
    {
        $idTrigger = StaticContainer::get(TriggersDao::class)->createTrigger($this->idSite, $this->containerVersion1, CustomEventTrigger::ID, 'StoredTrigger', ['eventName' => '{{InitialVariable1}}'], [
            ['actual' => true, 'comparison' => 'equals', 'expected' => '1'],
        ], $this->now);
        $trigger = StaticContainer::get(Trigger::class)->getContainerTrigger($this->idSite, $this->containerVersion1, $idTrigger);

        $this->model->copyReferencedVariables($trigger, $this->idSite, $this->containerVersion1, $this->idSite, $this->containerVersion2);

        $this->assertTrue($trigger['conditions'][0]['actual']);
        $this->assertNotEmpty($this->model->findVariableByName($this->idSite, $this->containerVersion2, 'InitialVariable1'));
    }

    public function testCopyReferencedVariablesCopiesAVariableWithANumericNameUsedAsConditionActual()
    {
        $this->addContainerVariable($this->idSite, $this->containerVersion1, null, '123', ['dataLayerName' => 'myNumericVariable'], '');
        $idTrigger = StaticContainer::get(TriggersDao::class)->createTrigger($this->idSite, $this->containerVersion1, WindowLoadedTrigger::ID, 'StoredTrigger', [], [
            ['actual' => 123, 'comparison' => 'equals', 'expected' => '1'],
        ], $this->now);
        $trigger = StaticContainer::get(Trigger::class)->getContainerTrigger($this->idSite, $this->containerVersion1, $idTrigger);

        $this->model->copyReferencedVariables($trigger, $this->idSite, $this->containerVersion1, $this->idSite, $this->containerVersion2);

        $this->assertNotEmpty($this->model->findVariableByName($this->idSite, $this->containerVersion2, '123'));
    }

    public function testCopyVariable()
    {
        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $this->containerVersion1), 'There should be one variable before copy');
        $idNewVariable = $this->model->copyVariable($this->idSite, $this->containerVersion1, $this->idVariable1);
        $this->assertGreaterThan(0, $idNewVariable);
        $this->assertNotSame($this->idVariable1, $idNewVariable);

        $this->assertCount(2, $this->model->getContainerVariables($this->idSite, $this->containerVersion1), 'There should be two variable after copy');

        $variable1 = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1);
        $variable2 = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $idNewVariable);

        $this->assertSame($variable1['name'] . ' (1)', $variable2['name'], 'The name should have been updated');
        unset($variable1['idvariable']);
        unset($variable2['idvariable']);
        unset($variable1['name']);
        unset($variable2['name']);

        $this->assertEquals($variable1, $variable2, 'The variable should match');
    }

    public function testCopyVariableDifferentContainer()
    {
        $containerModel = StaticContainer::get(Container::class);
        $context = WebContext::ID;
        $description = 'My description';

        $idContainer = $containerModel->addContainer($this->idSite, $context, 'FooContainer', $description, 0, 0, 0);
        $container = $containerModel->getContainer($this->idSite, $idContainer);
        $idContainerVersion = $container['draft']['idcontainerversion'];

        $this->assertCount(0, $this->model->getContainerVariables($this->idSite, $idContainerVersion), 'There should be no variables before copy');
        $idNewVariable = $this->model->copyVariable($this->idSite, $this->containerVersion1, $this->idVariable1, $this->idSite, $container['idcontainer']);
        $this->assertGreaterThan(0, $idNewVariable);
        $this->assertNotSame($this->idVariable1, $idNewVariable);

        $this->assertCount(1, $this->model->getContainerVariables($this->idSite, $idContainerVersion), 'There should be one variable after copy');

        $variable1 = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $this->idVariable1);
        $variable2 = $this->model->getContainerVariable($this->idSite, $idContainerVersion, $idNewVariable);

        $this->assertNotSame($variable1['idcontainerversion'], $variable2['idcontainerversion'], 'The version should be different');
        unset($variable1['idvariable']);
        unset($variable2['idvariable']);
        unset($variable1['idcontainerversion']);
        unset($variable2['idcontainerversion']);

        $this->assertEquals($variable1, $variable2, 'The variable should match');
    }

    public function testCopyVariableDifferentSiteRejectsCustomVariablesWithoutDestinationCapability()
    {
        $idVariable = $this->addContainerVariable(
            $this->idSite,
            $this->containerVersion1,
            CustomJsFunctionVariable::ID,
            'CrossSiteCustomVariable',
            ['jsFunction' => 'function () { return "test"; }'],
            ''
        );

        $containerModel = StaticContainer::get(Container::class);
        $idDestinationContainer = $containerModel->addContainer($this->idSite2, WebContext::ID, 'DestinationContainer', 'desc', 0, 0, 0);

        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesView = [$this->idSite, $this->idSite2];
        FakeAccess::$idSitesCapabilities = [UseCustomTemplates::ID => [$this->idSite]];

        $this->expectException(NoAccessException::class);
        $this->expectExceptionMessage('tagmanager_use_custom_templates');

        $this->model->copyVariable($this->idSite, $this->containerVersion1, $idVariable, $this->idSite2, $idDestinationContainer);
    }

    public function testCopyVariableNeedsCustomTemplatesCapabilityForANameACustomTemplateOfTheDestinationReferences()
    {
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, 'Constant', 'CopiedVariable', ['constantValue' => 'x'], '');

        $containerModel = StaticContainer::get(Container::class);
        $idDestinationContainer = $containerModel->addContainer($this->idSite2, WebContext::ID, 'DestinationContainer', 'desc', 0, 0, 0);
        $idDestinationVersion = $containerModel->getContainer($this->idSite2, $idDestinationContainer)['draft']['idcontainerversion'];
        $this->addContainerVariable($this->idSite2, $idDestinationVersion, CustomJsFunctionVariable::ID, 'ReferencingVariable', ['jsFunction' => 'function () { return {{CopiedVariable}}; }'], '');

        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesWrite = [$this->idSite, $this->idSite2];

        $this->expectException(NoAccessException::class);
        $this->expectExceptionMessage('tagmanager_use_custom_templates');

        $this->model->copyVariable($this->idSite, $this->containerVersion1, $idVariable, $this->idSite2, $idDestinationContainer);
    }

    public function testCopyVariableReferencingVariable()
    {
        $variableParams = ['jsFunction' => 'function () { return 12345; }'];
        $idVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, CustomJsFunctionVariable::ID, 'TestVariable', $variableParams);
        $this->assertSame(2, $idVariable);

        $idReferencingVariable = $this->addContainerVariable($this->idSite, $this->containerVersion1, CustomJsFunctionVariable::ID, 'ReferencingTestVariable', $parameters = ['jsFunction' => 'function () { return {{TestVariable}}; }']);
        $this->assertSame(3, $idReferencingVariable);

        $containerModel = StaticContainer::get(Container::class);
        $context = WebContext::ID;
        $description = 'My description';

        $idContainer = $containerModel->addContainer($this->idSite, $context, 'FooContainer', $description, 0, 0, 0);
        $container = $containerModel->getContainer($this->idSite, $idContainer);
        $idContainerVersion = $container['draft']['idcontainerversion'];

        $this->assertCount(0, $this->model->getContainerVariables($this->idSite, $idContainerVersion), 'There should be no variables before copy');
        $idNewVariable = $this->model->copyVariable($this->idSite, $this->containerVersion1, $idReferencingVariable, $this->idSite, $container['idcontainer']);
        $this->assertGreaterThan(0, $idNewVariable);
        $this->assertNotSame($idReferencingVariable, $idNewVariable);

        $this->assertCount(2, $this->model->getContainerVariables($this->idSite, $idContainerVersion), 'There should be two variables after copy');

        $variable1 = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $idReferencingVariable);
        $variable2 = $this->model->getContainerVariable($this->idSite, $idContainerVersion, $idNewVariable);

        $this->assertNotSame($variable1['idcontainerversion'], $variable2['idcontainerversion'], 'The version should be different');
        unset($variable1['idvariable']);
        unset($variable2['idvariable']);
        unset($variable1['idcontainerversion']);
        unset($variable2['idcontainerversion']);

        $this->assertEquals($variable1, $variable2, 'The variable should match');

        $variable1 = $this->model->getContainerVariable($this->idSite, $this->containerVersion1, $idVariable);
        $variable2 = $this->model->findVariableByName($this->idSite, $idContainerVersion, $variable1['name']);

        $this->assertNotSame($variable1['idcontainerversion'], $variable2['idcontainerversion'], 'The version should be different');
        unset($variable1['idvariable']);
        unset($variable2['idvariable']);
        unset($variable1['idcontainerversion']);
        unset($variable2['idcontainerversion']);

        $this->assertEquals($variable1, $variable2, 'The copied referenced variable should match');
    }

    public function testCopyVariableRejectsWriteUserWhenDestinationVersionReleasedToLive()
    {
        $containerModel = StaticContainer::get(Container::class);

        $idContainer = $containerModel->addContainer($this->idSite, WebContext::ID, 'LiveContainer', 'desc', 0, 0, 0);
        $container = $containerModel->getContainer($this->idSite, $idContainer);
        $idLiveVersion = $container['draft']['idcontainerversion'];
        $idVariable = $this->addContainerVariable($this->idSite, $idLiveVersion, null, 'LiveVariable', ['dataLayerName' => 'liveValue'], '');

        $containerModel->publishVersion($this->idSite, $idContainer, $idLiveVersion, 'live', 'superUserLogin');

        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesWrite = [$this->idSite];
        FakeAccess::$idSitesAdmin = [];

        $this->expectException(NoAccessException::class);
        $this->expectExceptionMessage('tagmanager_publish_live_container');

        $this->model->copyVariable($this->idSite, $idLiveVersion, $idVariable);
    }

    private function addContainerVariable($idSite, $idContainerVersion = 5, $type = null, $name = 'MyName', $parameters = [], $defaultValue = '', $lookupTable = [], $description = '')
    {
        if (!isset($type)) {
            $type = DataLayerVariable::ID;
        }

        return $this->model->addContainerVariable($idSite, $idContainerVersion, $type, $name, $parameters, $defaultValue, $lookupTable, $description);
    }

    private function updateContainerVariable($idSite, $idContainerVersion, $idVariable, $name = 'MyName', $parameters = [], $defaultValue = '', $lookupTable = [], $description = '')
    {
        return $this->model->updateContainerVariable($idSite, $idContainerVersion, $idVariable, $name, $parameters, $defaultValue, $lookupTable, $description);
    }
}
