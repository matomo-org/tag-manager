<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\tests\Integration\Model;

use Piwik\NoAccessException;
use Piwik\Container\StaticContainer;
use Piwik\Exception\ThingNotFoundException;
use Piwik\Exception\UnexpectedWebsiteFoundException;
use Piwik\Plugins\TagManager\Access\Capability\UseCustomTemplates;
use Piwik\Plugins\TagManager\Context\WebContext;
use Piwik\Plugins\TagManager\Dao\TagsDao;
use Piwik\Plugins\TagManager\Input\Name;
use Piwik\Plugins\TagManager\Model\Container;
use Piwik\Plugins\TagManager\Model\Tag;
use Piwik\Plugins\TagManager\Model\Trigger;
use Piwik\Plugins\TagManager\Model\Variable;
use Piwik\Plugins\TagManager\TagManager;
use Piwik\Plugins\TagManager\Template\Tag\CustomHtmlTag;
use Piwik\Plugins\TagManager\Template\Trigger\WindowLoadedTrigger;
use Piwik\Plugins\TagManager\Template\Variable\CustomJsFunctionVariable;
use Piwik\Plugins\TagManager\Template\Variable\DataLayerVariable;
use Piwik\Plugins\TagManager\tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Plugins\TagManager\tests\Framework\Mock\FakeAccessTagManager;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;
use Piwik\Url;

/**
 * @group TagManager
 * @group TagTest
 * @group Tag
 * @group Plugins
 */
class TagTest extends IntegrationTestCase
{
    private $now = '2018-01-01 02:03:04';

    /**
     * @var int
     */
    private $idSite;
    private $idSite2;
    private $idTrigger1;
    private $idTrigger2;
    private $idTrigger3;
    private $idTrigger4;

    private $containerVersion1 = 5;
    private $containerVersion2 = 6;

    private $idTag1;
    private $idTag2;

    /**
     * @var TagsDao;
     */
    private $dao;

    /**
     * @var Tag
     */
    private $model;

    public function setUp(): void
    {
        parent::setUp();
        FakeAccess::clearAccess(true);

        TagManager::$enableAutoContainerCreation = false;
        $this->idSite = Fixture::createWebsite('2014-03-04 05:06:07');
        $this->idSite2 = Fixture::createWebsite('2014-03-04 05:06:07');
        $this->dao = StaticContainer::get('Piwik\Plugins\TagManager\Dao\TagsDao');
        $this->model = StaticContainer::get('Piwik\Plugins\TagManager\Model\Tag');
        $this->model->setCurrentDateTime($this->now);

        $trigger = StaticContainer::get('Piwik\Plugins\TagManager\Model\Trigger');
        $this->idTrigger1 = $trigger->addContainerTrigger($this->idSite, $this->containerVersion1, WindowLoadedTrigger::ID, 'MyTrigger1', [], []);
        $this->idTrigger2 = $trigger->addContainerTrigger($this->idSite, $this->containerVersion2, WindowLoadedTrigger::ID, 'MyTrigger2', [], []);
        $this->idTrigger3 = $trigger->addContainerTrigger($this->idSite, $this->containerVersion1, WindowLoadedTrigger::ID, 'MyTrigger3', [], []);
        $this->idTrigger4 = $trigger->addContainerTrigger($this->idSite2, $this->containerVersion1, WindowLoadedTrigger::ID, 'MyTrigger3', [], []);

        $this->idTag1 = $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'InitialTag1', ['customHtml' => '<script></script>']);
        $this->idTag2 = $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'InitialTag2', ['customHtml' => '<script></script>'], $fireTriggerIds = [1], $blockTriggerIds = [], $fireLimit = null, $fireDelay = 0, $priority = 9999, $startDate = null, $endDate = null, $description = '', $status = 'paused');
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

    public function testGetFireLimits()
    {
        $fireLimits = $this->model->getFireLimits();
        $expected =  [
             [
                'id' => 'unlimited',
                'name' => 'Unlimited',
             ],
             [
                'id' => 'once_page',
                'name' => 'Once per pageview',
             ],
             [
                'id' => 'once_24hours',
                'name' => 'Once per 24 hours',
             ],
             [
                'id' => 'once_lifetime',
                'name' => 'Once in lifetime',
             ],
        ];
        $this->assertSame($expected, $fireLimits);
    }

    public function testAddContainerTagInvalidSite()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('idSite: An unexpected website was found');

        $this->addContainerTag($idSite = 999);
    }

    public function testAddContainerTagInvalidName()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Name: The value contains');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, str_pad('4', Name::MAX_LENGTH + 1));
    }

    public function testAddContainerTagMissingParameter()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Custom HTML: A value needs to be provided.');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = [], [$this->idTrigger1]);
    }

    public function testAddContainerTagInvalidParameter()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Custom HTML: A value needs to be provided.');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['customHtml' => ''], [$this->idTrigger1]);
    }

    public function testAddContainerTagCustomEventWithoutName()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Custom event name: A value needs to be provided.');

        $this->addContainerTag($this->idSite, $this->containerVersion1, 'Reddit', 'MyName', ['pixelId' => 'a2_test', 'eventName' => 'custom'], [$this->idTrigger1]);
    }

    /**
     * @dataProvider getInvalidOpenAIAdsPixelCustomEventNames
     */
    public function testAddContainerTagOpenAIAdsPixelInvalidCustomEventName(string $customEventName)
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The custom event name must be');

        $this->addContainerTag($this->idSite, $this->containerVersion1, 'OpenAIAdsPixel', 'MyName', ['pixelId' => 'test', 'eventName' => 'custom', 'customEventName' => $customEventName], [$this->idTrigger1]);
    }

    public function getInvalidOpenAIAdsPixelCustomEventNames(): array
    {
        return [
            ['order_created'],
            [' Custom '],
            ['signup done'],
        ];
    }

    /**
     * @dataProvider getInvalidTikTokCustomEventNames
     */
    public function testAddContainerTagTikTokInvalidCustomEventName(string $customEventName)
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The custom event name must be');

        $this->addContainerTag($this->idSite, $this->containerVersion1, 'TikTok', 'MyName', ['pixelId' => 'test', 'eventName' => 'custom', 'customEventName' => $customEventName], [$this->idTrigger1]);
    }

    public function getInvalidTikTokCustomEventNames(): array
    {
        return [
            ['1signup'],
            ['signup done'],
            [str_repeat('a', 51)],
            ['purchase'],
            ['CompletePayment'],
        ];
    }

    /**
     * @dataProvider getInvalidPinterestPixelCustomEventNames
     */
    public function testAddContainerTagPinterestPixelInvalidCustomEventName(string $customEventName)
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The custom event name must be');

        $this->addContainerTag($this->idSite, $this->containerVersion1, 'PinterestPixel', 'MyName', ['tagId' => 'test', 'eventName' => 'custom', 'customEventName' => $customEventName], [$this->idTrigger1]);
    }

    public function getInvalidPinterestPixelCustomEventNames(): array
    {
        return [
            ['took survey'],
            [str_repeat('a', 101)],
            ['Checkout'],
            ['custom'],
        ];
    }

    public function testAddContainerTagRedditCustomEventNameTooLong()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The custom event name must be at most 64 characters long.');

        $this->addContainerTag($this->idSite, $this->containerVersion1, 'Reddit', 'MyName', ['pixelId' => 'a2_test', 'eventName' => 'custom', 'customEventName' => str_repeat('a', 65)], [$this->idTrigger1]);
    }

    public function testAddContainerTagRedditAcceptsCustomEventNameOf64Characters()
    {
        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, 'Reddit', 'MyName', ['pixelId' => 'a2_test', 'eventName' => 'custom', 'customEventName' => str_repeat('a', 62) . ' é'], [$this->idTrigger1]);
        $this->assertGreaterThan(0, $idTag);
    }

    public function testAddContainerTagTikTokAndPinterestAcceptCustomEventNames()
    {
        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, 'TikTok', 'MyName', ['pixelId' => 'test', 'eventName' => 'custom', 'customEventName' => 'Signup_Done'], [$this->idTrigger1]);
        $this->assertGreaterThan(0, $idTag);

        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, 'PinterestPixel', 'MyName2', ['tagId' => 'test', 'eventName' => 'custom', 'customEventName' => '{{EventName}}'], [$this->idTrigger1]);
        $this->assertGreaterThan(0, $idTag);
    }

    public function testAddContainerTagHubSpotTrackingInvalidHubId()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The Hub ID must contain only digits.');

        $this->addContainerTag($this->idSite, $this->containerVersion1, 'HubSpotTracking', 'MyName', ['portalId' => '123/evil'], [$this->idTrigger1]);
    }

    public function testAddContainerTagHubSpotTrackingAcceptsHubIdAndVariable()
    {
        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, 'HubSpotTracking', 'MyName', ['portalId' => ' 1234567 '], [$this->idTrigger1]);
        $this->assertGreaterThan(0, $idTag);

        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, 'HubSpotTracking', 'MyName2', ['portalId' => '{{HubId}}'], [$this->idTrigger1]);
        $this->assertGreaterThan(0, $idTag);
    }

    public function testAddContainerTagOpenAIAdsPixelAmountWithoutCurrency()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Currency: A value needs to be provided.');

        $this->addContainerTag($this->idSite, $this->containerVersion1, 'OpenAIAdsPixel', 'MyName', ['pixelId' => 'test', 'eventName' => 'order_created', 'amount' => '10'], [$this->idTrigger1]);
    }

    public function testAddContainerTagOpenAIAdsPixelAcceptsVariableNameAndAmountWithCurrency()
    {
        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, 'OpenAIAdsPixel', 'MyName', ['pixelId' => 'test', 'eventName' => 'custom', 'customEventName' => '{{EventName}}'], [$this->idTrigger1]);
        $this->assertGreaterThan(0, $idTag);

        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, 'OpenAIAdsPixel', 'MyName2', ['pixelId' => 'test', 'eventName' => 'lead_created', 'amount' => '10', 'currency' => 'EUR'], [$this->idTrigger1]);
        $this->assertGreaterThan(0, $idTag);

        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, 'OpenAIAdsPixel', 'MyName3', ['pixelId' => 'test', 'eventName' => 'order_created', 'amount' => '10', 'currency' => '{{Currency}}'], [$this->idTrigger1]);
        $this->assertGreaterThan(0, $idTag);

        // The browser trims and uppercases the currency before sending it
        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, 'OpenAIAdsPixel', 'MyName4', ['pixelId' => 'test', 'eventName' => 'order_created', 'amount' => '10', 'currency' => ' eur '], [$this->idTrigger1]);
        $this->assertGreaterThan(0, $idTag);
    }

    /**
     * @dataProvider getInvalidCurrencies
     */
    public function testAddContainerTagOpenAIAdsPixelInvalidCurrency(string $currency)
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The currency must be a three-letter ISO 4217 code');

        $this->addContainerTag($this->idSite, $this->containerVersion1, 'OpenAIAdsPixel', 'MyName', ['pixelId' => 'test', 'eventName' => 'order_created', 'amount' => '12.50', 'currency' => $currency], [$this->idTrigger1]);
    }

    /**
     * @dataProvider getInvalidCurrencies
     */
    public function testAddContainerTagBingUETConversionInvalidCurrency(string $currency)
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The currency must be a three-letter ISO 4217 code');

        $this->addContainerTag($this->idSite, $this->containerVersion1, 'BingUETConversion', 'MyName', ['eventAction' => 'purchase', 'revenueValue' => '12.50', 'currency' => $currency], [$this->idTrigger1]);
    }

    public function testAddContainerTagBingUETConversionAcceptsValidCurrency()
    {
        foreach (['', 'EUR', ' eur ', '{{Currency}}'] as $i => $currency) {
            $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, 'BingUETConversion', 'MyName' . $i, ['eventAction' => 'purchase', 'revenueValue' => '12.50', 'currency' => $currency], [$this->idTrigger1]);
            $this->assertGreaterThan(0, $idTag);
        }
    }

    public function getInvalidCurrencies(): array
    {
        return [
            ['EURO'],
            ['€'],
            ['EU'],
        ];
    }

    public function testAddContainerTagMissingFireTrigger()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Fire Trigger: A value needs to be provided.');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['customHtml' => '<div></div>'], []);
    }

    public function testAddContainerTagInvalidFireTrigger()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Fire Trigger: The trigger "2"');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger2]);
    }

    public function testAddContainerTagInvalidBlockTrigger()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Block Trigger: The trigger "9999"');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [9999]);
    }

    public function testAddContainerTagInvalidFireLimit()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Fire limit: The value "firelimit" is not allowed');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], 'firelimit');
    }

    public function testAddContainerTagInvalidFireDelay()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Fire delay: The value is not a number.');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 'foobar99999999999');
    }

    public function testAddContainerTagInvalidPriority()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Priority: The value is not a number.');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 9, 'foobar99999999999');
    }

    public function testAddContainerTagInvalidStartDate()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Start date: Date format must be');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 9, '99', '2099-43-31 14:99:99');
    }

    public function testAddContainerTagInvalidEndDate()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('End date: Date format must be');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 9, '99', '2018-03-01 01:01:01', '2099-43-31 14:99:99');
    }

    public function testAddContainerTagEndDateBeforeStartDate()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The start date needs to be earlier than the end date');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = null, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 9, '99', '2018-03-01 01:01:01', '2017-03-01 01:01:01');
    }

    public function testAddContainerTagInvalidType()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The tag "foobarbaz" is not supported');

        $this->addContainerTag($this->idSite, $this->containerVersion1, $type = 'foobarbaz', 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED);
    }

    public function testAddContainerTagSuccessMinimal()
    {
        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, CustomHtmlTag::ID, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 0, '0', false, false);
        $this->assertSame(3, $idTag);

        $tag = $this->model->getContainerTag($this->idSite, $this->containerVersion1, $idTag);

        $expected =  [
            'idtag' => 3,
            'idcontainerversion' => 5,
            'idsite' => 1,
            'type' => 'CustomHtml',
            'name' => 'MyName',
            'description' => '',
            'status' => 'active',
            'parameters' =>
                 [
                    'customHtml' => '<div></div>',
                    'htmlPosition' => 'bodyEnd'
                ],
            'fire_trigger_ids' =>  [1],
            'block_trigger_ids' =>  [],
            'fire_limit' => 'unlimited',
            'priority' => 0,
            'fire_delay' => 0,
            'start_date' => null,
            'end_date' => null,
            'created_date' => '2018-01-01 02:03:04',
            'updated_date' => '2018-01-01 02:03:04',
            'created_date_pretty' => 'Jan 1, 2018 02:03:04',
            'updated_date_pretty' => 'Jan 1, 2018 02:03:04',
            'typeMetadata' =>
                 [
                    'id' => 'CustomHtml',
                    'name' => 'Custom HTML',
                    'description' => 'Allows you to embed any custom HTML, for example JavaScript or CSS Styles.',
                    'category' => 'Custom',
                    'icon' => 'plugins/TagManager/images/icons/code.svg',
                    'help' => 'The Custom HTML tag allows you to embed any tag which is not supported yet. The possibilities with this tag are pretty much unlimited.',
                    'order' => 9999,
                    'contexts' =>
                         ['web'],
                    'hasAdvancedSettings' => true,
                    'isCustomTemplate' => true,
                    'parameters' =>
                         [
                                 [
                                    'name' => 'customHtml',
                                    'title' => 'Custom HTML',
                                    'value' => '<div></div>',
                                    'defaultValue' => '',
                                    'type' => 'string',
                                    'uiControl' => 'textarea',
                                    'uiControlAttributes' =>
                                         [
                                             'language' => 'html',
                                             'parseVariables' => true,
                                        ],
                                    'availableValues' => null,
                                    'description' => 'This tag is ideal when you need to add for example custom styles or custom JavaScript or when you are looking for a specific tag which is not yet supported. With this tag you can append any HTML to the bottom of your page, add styles, or execute JavaScript. Note: You can replace content within the HTML with variables by putting a variable name in curly brackets like this {{PageUrl}}.',
                                    'inlineHelp' => Url::getExternalLinkTag('https://matomo.org/faq/tag-manager/faq_26815/?mtm_campaign=Matomo_App&mtm_source=Matomo_App_OnPremise&mtm_medium=App.TagManager.getParameters') . 'Learn more</a>',
                                    'introduction' => null,
                                    'condition' => null,
                                    'fullWidth' => false,
                                    'component' => [
                                        'plugin' => 'TagManager',
                                        'name' => 'FieldCodeEditor',
                                    ],
                                 ],
                                 [
                                    'name' => 'htmlPosition',
                                    'title' => 'Position',
                                    'value' => 'bodyEnd',
                                    'defaultValue' => 'bodyEnd',
                                    'type' => 'string',
                                    'uiControl' => 'select',
                                    'uiControlAttributes' => [
                                    ],
                                    'availableValues' => [
                                        'headStart' => 'Head Start',
                                        'headEnd' => 'Head End',
                                        'bodyStart' => 'Body Start',
                                        'bodyEnd' => 'Body End',
                                    ],
                                    'description' => 'Define the position of where the HTML should be inserted into your website.',
                                    'inlineHelp' => null,
                                    'introduction' => null,
                                    'condition' => null,
                                    'fullWidth' => false,
                                 ]
                        ],
                ],
        ];

        $tag['typeMetadata']['parameters'][1]['availableValues'] = (array) $tag['typeMetadata']['parameters'][1]['availableValues'];
        $this->assertSame($expected, $tag);
    }

    public function testAddContainerTagSuccessFull()
    {
        $description = 'Test description of MyName tag';
        $idTag = $this->addContainerTag($this->idSite, $this->containerVersion1, CustomHtmlTag::ID, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [$this->idTrigger3], Tag::FIRE_LIMIT_ONCE_IN_LIFETIME, 9, '99', '2017-03-01 01:01:01', '2018-03-01 01:01:01', $description);
        $this->assertSame(3, $idTag);

        $tag = $this->model->getContainerTag($this->idSite, $this->containerVersion1, $idTag);

        $expected =  [
            'idtag' => $idTag,
            'idcontainerversion' => 5,
            'idsite' => 1,
            'type' => 'CustomHtml',
            'name' => 'MyName',
            'description' => $description,
            'status' => 'active',
            'parameters' =>
                 [
                    'customHtml' => '<div></div>',
                    'htmlPosition' => 'bodyEnd'
                ],
            'fire_trigger_ids' => [1],
            'block_trigger_ids' => [3],
            'fire_limit' => 'once_lifetime',
            'priority' => 99,
            'fire_delay' => 9,
            'start_date' => '2017-03-01 01:01:01',
            'end_date' => '2018-03-01 01:01:01',
            'created_date' => '2018-01-01 02:03:04',
            'updated_date' => '2018-01-01 02:03:04',
            'created_date_pretty' => 'Jan 1, 2018 02:03:04',
            'updated_date_pretty' => 'Jan 1, 2018 02:03:04',
            'typeMetadata' =>
                 [
                    'id' => 'CustomHtml',
                    'name' => 'Custom HTML',
                    'description' => 'Allows you to embed any custom HTML, for example JavaScript or CSS Styles.',
                    'category' => 'Custom',
                    'icon' => 'plugins/TagManager/images/icons/code.svg',
                    'help' => 'The Custom HTML tag allows you to embed any tag which is not supported yet. The possibilities with this tag are pretty much unlimited.',
                    'order' => 9999,
                    'contexts' => ['web'],
                    'hasAdvancedSettings' => true,
                    'isCustomTemplate' => true,
                    'parameters' =>
                         [
                                 [
                                    'name' => 'customHtml',
                                    'title' => 'Custom HTML',
                                    'value' => '<div></div>',
                                    'defaultValue' => '',
                                    'type' => 'string',
                                    'uiControl' => 'textarea',
                                    'uiControlAttributes' =>
                                         [
                                             'language' => 'html',
                                             'parseVariables' => true,
                                        ],
                                    'availableValues' => null,
                                    'description' => 'This tag is ideal when you need to add for example custom styles or custom JavaScript or when you are looking for a specific tag which is not yet supported. With this tag you can append any HTML to the bottom of your page, add styles, or execute JavaScript. Note: You can replace content within the HTML with variables by putting a variable name in curly brackets like this {{PageUrl}}.',
                                    'inlineHelp' => Url::getExternalLinkTag('https://matomo.org/faq/tag-manager/faq_26815/?mtm_campaign=Matomo_App&mtm_source=Matomo_App_OnPremise&mtm_medium=App.TagManager.getParameters') . 'Learn more</a>',
                                    'introduction' => null,
                                    'condition' => null,
                                    'fullWidth' => false,
                                    'component' => [
                                        'plugin' => 'TagManager',
                                        'name' => 'FieldCodeEditor',
                                    ],
                                 ],
                                 [
                                    'name' => 'htmlPosition',
                                    'title' => 'Position',
                                    'value' => 'bodyEnd',
                                    'defaultValue' => 'bodyEnd',
                                    'type' => 'string',
                                    'uiControl' => 'select',
                                    'uiControlAttributes' => [
                                    ],
                                    'availableValues' => [
                                        'headStart' => 'Head Start',
                                        'headEnd' => 'Head End',
                                        'bodyStart' => 'Body Start',
                                        'bodyEnd' => 'Body End',
                                    ],
                                    'description' => 'Define the position of where the HTML should be inserted into your website.',
                                    'inlineHelp' => null,
                                    'introduction' => null,
                                    'condition' => null,
                                    'fullWidth' => false,
                                 ]
                        ],
                ],
        ];

        $tag['typeMetadata']['parameters'][1]['availableValues'] = (array) $tag['typeMetadata']['parameters'][1]['availableValues'];
        $this->assertSame($expected, $tag);
    }

    public function testUpdateContainerTagInvalidSite()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('idSite: An unexpected website was found');

        $this->updateContainerTag($idSite = 999, $this->containerVersion1, $this->idTag1);
    }

    public function testUpdateContainerTagInvalidName()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Name: The value contains');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, str_pad('4', Name::MAX_LENGTH + 1));
    }

    public function testUpdateContainerTagInvalidParameter()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Custom HTML: A value needs to be provided.');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyName', $parameters = ['customHtml' => ''], [$this->idTrigger1]);
    }

    public function testUpdateContainerTagMissingFireTrigger()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Fire Trigger: A value needs to be provided.');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyName', $parameters = ['customHtml' => '<div></div>'], []);
    }

    public function testUpdateContainerTagInvalidFireTrigger()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Fire Trigger: The trigger "2"');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger2]);
    }

    public function testUpdateContainerTagInvalidBlockTrigger()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Block Trigger: The trigger "9999"');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [9999]);
    }

    public function testUpdateContainerTagInvalidFireLimit()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Fire limit: The value "firelimit" is not allowed');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], 'firelimit');
    }

    public function testUpdateContainerTagInvalidFireDelay()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Fire delay: The value is not a number.');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 'foobar99999999999');
    }

    public function testUpdateContainerTagInvalidPriority()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Priority: The value is not a number.');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 9, 'foobar99999999999');
    }

    public function testUpdateContainerTagInvalidStartDate()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Start date: Date format must be');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 9, '99', '2099-43-31 14:99:99');
    }

    public function testUpdateContainerTagInvalidEndDate()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('End date: Date format must be');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 9, '99', '2018-03-01 01:01:01', '2099-43-31 14:99:99');
    }

    public function testUpdateContainerTagEndDateBeforeStartDate()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The start date needs to be earlier than the end date');

        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [], Tag::FIRE_LIMIT_UNLIMITED, 9, '99', '2018-03-01 01:01:01', '2017-03-01 01:01:01');
    }

    public function testUpdateContainerTagSuccess()
    {
        $description = 'Test updated description for MyUpdatedName tag';
        $this->model->setCurrentDateTime('2018-02-01 05:06:07');
        $this->updateContainerTag($this->idSite, $this->containerVersion1, $this->idTag1, 'MyUpdatedName', $parameters = ['customHtml' => '<div></div>'], [$this->idTrigger1], [$this->idTrigger3], Tag::FIRE_LIMIT_ONCE_IN_LIFETIME, 9, '99', '2017-03-01 01:01:01', '2018-03-01 01:01:01', $description);

        $tag = $this->model->getContainerTag($this->idSite, $this->containerVersion1, $this->idTag1);

        $expected =  [
            'idtag' => $this->idTag1,
            'idcontainerversion' => 5,
            'idsite' => 1,
            'type' => 'CustomHtml',
            'name' => 'MyUpdatedName',
            'description' => $description,
            'status' => 'active',
            'parameters' =>
                 [
                    'customHtml' => '<div></div>',
                    'htmlPosition' => 'bodyEnd'
                ],
            'fire_trigger_ids' => [1],
            'block_trigger_ids' => [3],
            'fire_limit' => 'once_lifetime',
            'priority' => 99,
            'fire_delay' => 9,
            'start_date' => '2017-03-01 01:01:01',
            'end_date' => '2018-03-01 01:01:01',
            'created_date' => '2018-01-01 02:03:04',
            'updated_date' => '2018-02-01 05:06:07',
            'created_date_pretty' => 'Jan 1, 2018 02:03:04',
            'updated_date_pretty' => 'Feb 1, 2018 05:06:07',
            'typeMetadata' =>
                 [
                    'id' => 'CustomHtml',
                    'name' => 'Custom HTML',
                    'description' => 'Allows you to embed any custom HTML, for example JavaScript or CSS Styles.',
                    'category' => 'Custom',
                    'icon' => 'plugins/TagManager/images/icons/code.svg',
                    'help' => 'The Custom HTML tag allows you to embed any tag which is not supported yet. The possibilities with this tag are pretty much unlimited.',
                    'order' => 9999,
                    'contexts' => ['web'],
                    'hasAdvancedSettings' => true,
                    'isCustomTemplate' => true,
                    'parameters' =>
                         [
                             [
                                'name' => 'customHtml',
                                'title' => 'Custom HTML',
                                'value' => '<div></div>',
                                'defaultValue' => '',
                                'type' => 'string',
                                'uiControl' => 'textarea',
                                'uiControlAttributes' =>
                                     [
                                         'language' => 'html',
                                         'parseVariables' => true,
                                    ],
                                'availableValues' => null,
                                'description' => 'This tag is ideal when you need to add for example custom styles or custom JavaScript or when you are looking for a specific tag which is not yet supported. With this tag you can append any HTML to the bottom of your page, add styles, or execute JavaScript. Note: You can replace content within the HTML with variables by putting a variable name in curly brackets like this {{PageUrl}}.',
                                'inlineHelp' => Url::getExternalLinkTag('https://matomo.org/faq/tag-manager/faq_26815/?mtm_campaign=Matomo_App&mtm_source=Matomo_App_OnPremise&mtm_medium=App.TagManager.getParameters') . 'Learn more</a>',
                                'introduction' => null,
                                'condition' => null,
                                'fullWidth' => false,
                                'component' => [
                                    'plugin' => 'TagManager',
                                    'name' => 'FieldCodeEditor',
                                ],
                             ],
                             [
                                'name' => 'htmlPosition',
                                'title' => 'Position',
                                'value' => 'bodyEnd',
                                'defaultValue' => 'bodyEnd',
                                'type' => 'string',
                                'uiControl' => 'select',
                                'uiControlAttributes' => [
                                ],
                                'availableValues' => [
                                    'headStart' => 'Head Start',
                                    'headEnd' => 'Head End',
                                    'bodyStart' => 'Body Start',
                                    'bodyEnd' => 'Body End',
                                ],
                                'description' => 'Define the position of where the HTML should be inserted into your website.',
                                'inlineHelp' => null,
                                'introduction' => null,
                                'condition' => null,
                                'fullWidth' => false,
                             ]
                        ],
                ],
        ];

        $tag['typeMetadata']['parameters'][1]['availableValues'] = (array) $tag['typeMetadata']['parameters'][1]['availableValues'];
        $this->assertSame($expected, $tag);
    }

    public function testGetContainer()
    {
        // no need to create new test for this
        $this->testAddContainerTagSuccessFull();
        $this->testUpdateContainerTagSuccess();
    }

    public function testGetContainerDoesNotExist()
    {
        $this->assertFalse($this->model->getContainerTag(999, $this->containerVersion1, $this->idTag1));
        $this->assertFalse($this->model->getContainerTag($this->idSite, 9999, $this->idTag1));
        $this->assertFalse($this->model->getContainerTag($this->idSite, $this->containerVersion1, 9999));
        // make sure when all params correct we do find the tag
        $this->assertNotEmpty($this->model->getContainerTag($this->idSite, $this->containerVersion1, $this->idTag1));
    }

    public function testGetContainerDoesNotReturnDeletedTag()
    {
        $this->assertNotEmpty($this->model->getContainerTag($this->idSite, $this->containerVersion1, $this->idTag1));
        $this->model->deleteContainerTag($this->idSite, $this->containerVersion1, $this->idTag1);
        $this->assertFalse($this->model->getContainerTag($this->idSite, $this->containerVersion1, $this->idTag1));
    }

    public function testGetContainerWhenRelatedTypeNoLongerExistsIgnoredTypeMetadata()
    {
        $this->dao->updateTagColumns($this->idSite, $this->containerVersion1, $this->idTag1, ['type' => 'Foo']);
        $tag = $this->model->getContainerTag($this->idSite, $this->containerVersion1, $this->idTag1);

        $this->assertSame([
            'idtag' => 1,
            'idcontainerversion' => 5,
            'idsite' => 1,
            'type' => 'Foo',
            'name' => 'InitialTag1',
            'description' => '',
            'status' => 'active',
            'parameters' =>
                 [
                    'customHtml' => '<script></script>'
                ],
            'fire_trigger_ids' =>
                 [1
                ],
            'block_trigger_ids' =>
                 [
                ],
            'fire_limit' => 'unlimited',
            'priority' => 9999,
            'fire_delay' => 0,
            'start_date' => '2018-01-01 02:03:04',
            'end_date' => '2018-01-01 02:03:04',
            'created_date' => '2018-01-01 02:03:04',
            'updated_date' => '2018-01-01 02:03:04',
            'created_date_pretty' => 'Jan 1, 2018 02:03:04',
            'updated_date_pretty' => 'Jan 1, 2018 02:03:04',
            'typeMetadata' => null,
        ], $tag);
    }

    public function testGetContainerTagsNoTagMatches()
    {
        $this->assertSame([], $this->model->getContainerTags(999, $this->containerVersion1));
        $this->assertSame([], $this->model->getContainerTags($this->idSite, 999));

        // make sure with correct params we do get a result
        $this->assertNotEmpty($this->model->getContainerTags($this->idSite, $this->containerVersion1));
    }

    public function testGetContainerTagsDoesNotReturnDeleted()
    {
        $tags = $this->model->getContainerTags($this->idSite, $this->containerVersion1);
        $this->assertCount(2, $tags);
        $this->assertSame('active', $tags[0]['status']);
        $this->assertSame('paused', $tags[1]['status']);
        $this->model->deleteContainerTag($this->idSite, $this->containerVersion1, $this->idTag1);
        $this->model->deleteContainerTag($this->idSite, $this->containerVersion1, $this->idTag2);
        $this->assertSame([], $this->model->getContainerTags($this->idSite, $this->containerVersion1));
    }

    public function testGetContainerTagsOnlyReturnsContainersForThatSiteAndVersion()
    {
        $params = ['customHtml' => '<div>foo</div>'];
        $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'v1', $params);
        $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'v2', $params);
        $this->addContainerTag($this->idSite2, $this->containerVersion1, null, 'v2', $params, [$this->idTrigger4]);
        $this->addContainerTag($this->idSite2, $this->containerVersion1, null, 'v3', $params, [$this->idTrigger4]);
        $this->addContainerTag($this->idSite, $this->containerVersion2, null, 'v4', $params, [$this->idTrigger2]);

        $this->assertCount(4, $this->model->getContainerTags($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerTags($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerTags($this->idSite, $this->containerVersion2));
        $this->assertCount(0, $this->model->getContainerTags($this->idSite2, $this->containerVersion2));
        $this->assertSame([], $this->model->getContainerTags($this->idSite2, $this->containerVersion2));
    }

    public function testGetContainerTagsFormatsValues()
    {
        $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'v1', ['customHtml' => '<div>foo</div>']);
        $tags = $this->model->getContainerTags($this->idSite, $this->containerVersion1);

        $this->assertCount(3, $tags);
        foreach ($tags as $tag) {
            $this->assertNotEmpty($tag['typeMetadata']);
        }
    }

    public function testDeleteContainerTag()
    {
        $params = ['customHtml' => '<div>foo</div>'];
        $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'v1', $params);
        $idTag3 = $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'v2', $params);
        $this->addContainerTag($this->idSite2, $this->containerVersion1, null, 'v2', $params, [$this->idTrigger4]);
        $this->addContainerTag($this->idSite2, $this->containerVersion1, null, 'v3', $params, [$this->idTrigger4]);
        $this->addContainerTag($this->idSite, $this->containerVersion2, null, 'v4', $params, [$this->idTrigger2]);

        $this->model->setCurrentDateTime('2019-03-04 03:03:03');

        $this->assertCount(4, $this->model->getContainerTags($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerTags($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerTags($this->idSite, $this->containerVersion2));

        // deletes nothing when no match
        $this->model->deleteContainerTag($this->idSite, $this->containerVersion1, 9999);
        $this->model->deleteContainerTag($this->idSite, 9999, $idTag3);

        // an unknown site is rejected rather than silently ignored
        try {
            $this->model->deleteContainerTag(9999, $this->containerVersion1, $idTag3);
            $this->fail('Expected an exception when the site does not exist');
        } catch (UnexpectedWebsiteFoundException $e) {
            // expected
        }

        $this->assertCount(4, $this->model->getContainerTags($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerTags($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerTags($this->idSite, $this->containerVersion2));

        $this->model->deleteContainerTag($this->idSite, $this->containerVersion1, $idTag3);

        // removes correct one
        $this->assertCount(3, $this->model->getContainerTags($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerTags($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerTags($this->idSite, $this->containerVersion2));

        // sets updated date etc
        $tags = $this->dao->getAllTags();
        $count = 0;
        foreach ($tags as $tag) {
            if ($tag['idtag'] === $idTag3) {
                $count++;
                $this->assertSame(TagsDao::STATUS_DELETED, $tag['status']);
                $this->assertSame('2019-03-04 03:03:03', $tag['deleted_date']);
            } else {
                $this->assertNotSame(TagsDao::STATUS_DELETED, $tag['status']);
                $this->assertEmpty($tag['deleted_date']);
            }
        }
        // make sure above assertion was executed
        $this->assertSame(1, $count);
    }

    public function testPauseContainerTag()
    {
        $params = ['customHtml' => '<div>foo</div>'];
        $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'v1', $params);
        $idTag3 = $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'v2', $params);
        $this->addContainerTag($this->idSite2, $this->containerVersion1, null, 'v2', $params, [$this->idTrigger4]);
        $this->addContainerTag($this->idSite2, $this->containerVersion1, null, 'v3', $params, [$this->idTrigger4]);
        $this->addContainerTag($this->idSite, $this->containerVersion2, null, 'v4', $params, [$this->idTrigger2]);

        $this->model->setCurrentDateTime('2019-03-04 03:03:03');

        $this->assertCount(4, $this->model->getContainerTags($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerTags($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerTags($this->idSite, $this->containerVersion2));

        // deletes nothing when no match
        $this->model->pauseContainerTag($this->idSite, $this->containerVersion1, 9999);
        $this->model->pauseContainerTag($this->idSite, 9999, $idTag3);

        // an unknown site is rejected rather than silently ignored
        try {
            $this->model->pauseContainerTag(9999, $this->containerVersion1, $idTag3);
            $this->fail('Expected an exception when the site does not exist');
        } catch (UnexpectedWebsiteFoundException $e) {
            // expected
        }

        $this->assertCount(4, $this->model->getContainerTags($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerTags($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerTags($this->idSite, $this->containerVersion2));

        $this->model->pauseContainerTag($this->idSite, $this->containerVersion1, $idTag3);

        // removes correct one
        $this->assertCount(4, $this->model->getContainerTags($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerTags($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerTags($this->idSite, $this->containerVersion2));

        // sets updated date etc
        $tags = $this->dao->getAllTags();
        $count = 0;
        foreach ($tags as $tag) {
            if ($tag['idtag'] === $idTag3 || $tag['idtag'] === $this->idTag2) {
                $count++;
                $this->assertSame(TagsDao::STATUS_PAUSED, $tag['status']);
                $this->assertEmpty($tag['deleted_date']);
            } else {
                $this->assertSame(TagsDao::STATUS_ACTIVE, $tag['status']);
                $this->assertEmpty($tag['deleted_date']);
            }
        }
        // make sure above assertion was executed
        $this->assertSame(2, $count);
    }

    public function testResumeContainerTag()
    {
        $params = ['customHtml' => '<div>foo</div>'];
        $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'v1', $params);
        $idTag3 = $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'v2', $params);
        $this->addContainerTag($this->idSite2, $this->containerVersion1, null, 'v2', $params, [$this->idTrigger4]);
        $this->addContainerTag($this->idSite2, $this->containerVersion1, null, 'v3', $params, [$this->idTrigger4]);
        $this->addContainerTag($this->idSite, $this->containerVersion2, null, 'v4', $params, [$this->idTrigger2]);

        $this->model->setCurrentDateTime('2019-03-04 03:03:03');

        $this->assertCount(4, $this->model->getContainerTags($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerTags($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerTags($this->idSite, $this->containerVersion2));

        // deletes nothing when no match
        $this->model->pauseContainerTag($this->idSite, $this->containerVersion1, 9999);
        $this->model->resumeContainerTag($this->idSite, $this->containerVersion1, 9999);
        $this->model->pauseContainerTag($this->idSite, 9999, $idTag3);
        $this->model->resumeContainerTag($this->idSite, 9999, $idTag3);

        // an unknown site is rejected rather than silently ignored
        try {
            $this->model->pauseContainerTag(9999, $this->containerVersion1, $idTag3);
            $this->fail('Expected an exception when the site does not exist');
        } catch (UnexpectedWebsiteFoundException $e) {
            // expected
        }
        try {
            $this->model->resumeContainerTag(9999, $this->containerVersion1, $idTag3);
            $this->fail('Expected an exception when the site does not exist');
        } catch (UnexpectedWebsiteFoundException $e) {
            // expected
        }

        $this->assertCount(4, $this->model->getContainerTags($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerTags($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerTags($this->idSite, $this->containerVersion2));

        $this->model->pauseContainerTag($this->idSite, $this->containerVersion1, $idTag3);

        // removes correct one
        $this->assertCount(4, $this->model->getContainerTags($this->idSite, $this->containerVersion1));
        $this->assertCount(2, $this->model->getContainerTags($this->idSite2, $this->containerVersion1));
        $this->assertCount(1, $this->model->getContainerTags($this->idSite, $this->containerVersion2));

        // sets updated date etc
        $tags = $this->dao->getAllTags();
        $count = 0;
        foreach ($tags as $tag) {
            if ($tag['idtag'] === $idTag3 || $tag['idtag'] === $this->idTag2) {
                $count++;
                $this->assertSame(TagsDao::STATUS_PAUSED, $tag['status']);
                $this->assertEmpty($tag['deleted_date']);
            } else {
                $this->assertSame(TagsDao::STATUS_ACTIVE, $tag['status']);
                $this->assertEmpty($tag['deleted_date']);
            }
        }
        // make sure above assertion was executed
        $this->assertSame(2, $count);

        $this->model->resumeContainerTag($this->idSite, $this->containerVersion1, $this->idTag2);
        $this->model->resumeContainerTag($this->idSite, $this->containerVersion1, $idTag3);
        $tags = $this->dao->getAllTags();
        $count = 0;
        foreach ($tags as $tag) {
            $count++;
            $this->assertSame(TagsDao::STATUS_ACTIVE, $tag['status']);
            $this->assertEmpty($tag['deleted_date']);
        }
        // make sure above assertion was executed
        $this->assertSame(7, $count);
    }

    public function testUpdateParametersSuccess()
    {
        $this->model->setCurrentDateTime('2018-02-01 05:06:07');
        $this->model->updateParameters($this->idSite, $this->containerVersion1, $this->idTag1, $parameters = ['customHtml' => '<div></div>']);

        $tag = $this->model->getContainerTag($this->idSite, $this->containerVersion1, $this->idTag1);
        $expected =  [
            'idtag' => 1,
            'idcontainerversion' => 5,
            'idsite' => 1,
            'type' => 'CustomHtml',
            'name' => 'InitialTag1',
            'description' => '',
            'status' => 'active',
            'parameters' =>
                 [
                    'customHtml' => '<div></div>',
                    'htmlPosition' => 'bodyEnd'
                ],
            'fire_trigger_ids' =>
                 [
                    1
                ],
            'block_trigger_ids' =>
                 [
                ],
            'fire_limit' => 'unlimited',
            'priority' => 9999,
            'fire_delay' => 0,
            'start_date' => '2018-01-01 02:03:04',
            'end_date' => '2018-01-01 02:03:04',
            'created_date' => '2018-01-01 02:03:04',
            'updated_date' => '2018-02-01 05:06:07',
            'created_date_pretty' => 'Jan 1, 2018 02:03:04',
            'updated_date_pretty' => 'Feb 1, 2018 05:06:07',
            'typeMetadata' =>
                 [
                    'id' => 'CustomHtml',
                    'name' => 'Custom HTML',
                    'description' => 'Allows you to embed any custom HTML, for example JavaScript or CSS Styles.',
                    'category' => 'Custom',
                    'icon' => 'plugins/TagManager/images/icons/code.svg',
                    'help' => 'The Custom HTML tag allows you to embed any tag which is not supported yet. The possibilities with this tag are pretty much unlimited.',
                    'order' => 9999,
                    'contexts' =>
                         [
                            0 => 'web',
                        ],
                    'hasAdvancedSettings' => true,
                    'isCustomTemplate' => true,
                    'parameters' =>
                         [
                                 [
                                    'name' => 'customHtml',
                                    'title' => 'Custom HTML',
                                    'value' => '<div></div>',
                                    'defaultValue' => '',
                                    'type' => 'string',
                                    'uiControl' => 'textarea',
                                    'uiControlAttributes' =>
                                         [
                                             'language' => 'html',
                                             'parseVariables' => true,
                                        ],
                                    'availableValues' => null,
                                    'description' => 'This tag is ideal when you need to add for example custom styles or custom JavaScript or when you are looking for a specific tag which is not yet supported. With this tag you can append any HTML to the bottom of your page, add styles, or execute JavaScript. Note: You can replace content within the HTML with variables by putting a variable name in curly brackets like this {{PageUrl}}.',
                                    'inlineHelp' => Url::getExternalLinkTag('https://matomo.org/faq/tag-manager/faq_26815/?mtm_campaign=Matomo_App&mtm_source=Matomo_App_OnPremise&mtm_medium=App.TagManager.getParameters') . 'Learn more</a>',
                                    'introduction' => null,
                                    'condition' => null,
                                    'fullWidth' => false,
                                    'component' => [
                                        'plugin' => 'TagManager',
                                        'name' => 'FieldCodeEditor',
                                    ],
                                 ],
                                 [
                                    'name' => 'htmlPosition',
                                    'title' => 'Position',
                                    'value' => 'bodyEnd',
                                    'defaultValue' => 'bodyEnd',
                                    'type' => 'string',
                                    'uiControl' => 'select',
                                    'uiControlAttributes' => [
                                    ],
                                    'availableValues' => [
                                        'headStart' => 'Head Start',
                                        'headEnd' => 'Head End',
                                        'bodyStart' => 'Body Start',
                                        'bodyEnd' => 'Body End',
                                    ],
                                    'description' => 'Define the position of where the HTML should be inserted into your website.',
                                    'inlineHelp' => null,
                                    'introduction' => null,
                                    'condition' => null,
                                    'fullWidth' => false,
                                 ]
                        ],
                ],
        ];

        $tag['typeMetadata']['parameters'][1]['availableValues'] = (array) $tag['typeMetadata']['parameters'][1]['availableValues'];

        $this->assertSame($expected, $tag);
    }

    public function testUpdateParametersValidatesParameters()
    {
        $this->expectException(\Piwik\Validators\Exception::class);
        $this->expectExceptionMessage('Custom HTML: A value needs to be provided.');

        $this->model->updateParameters($this->idSite, $this->containerVersion1, $this->idTag1, $parameters = ['customHtml' => '']);
    }

    public function testCopyTag()
    {
        $idNewTag = $this->model->copyTag($this->idSite, $this->containerVersion1, $this->idTag1);

        $tag1 = $this->model->getContainerTag($this->idSite, $this->containerVersion1, $this->idTag1);
        $newTag = $this->model->getContainerTag($this->idSite, $this->containerVersion1, $idNewTag);

        // Make sure that the name is different and then clear it
        $this->assertNotSame($tag1['name'], $newTag['name']);
        unset($tag1['name']);
        unset($newTag['name']);
        unset($tag1['idtag']);
        unset($newTag['idtag']);

        $this->assertEquals($tag1, $newTag);
    }

    public function testCopyTagToMissingContainerThrowsNotFound()
    {
        $this->expectException(ThingNotFoundException::class);
        $this->expectExceptionCode(404);

        $this->model->copyTag($this->idSite, $this->containerVersion1, $this->idTag1, $this->idSite, 'missing');
    }

    public function testCopyTagDifferentContainer()
    {
        $containerModel = StaticContainer::get(Container::class);
        $context = WebContext::ID;
        $description = 'My description';

        $idContainer = $containerModel->addContainer($this->idSite, $context, 'FooContainer', $description, 0, 0, 0);
        $container = $containerModel->getContainer($this->idSite, $idContainer);
        $idContainerVersion = $container['draft']['idcontainerversion'];

        $triggerModel = StaticContainer::get(Trigger::class);
        $this->assertCount(0, $triggerModel->getContainerTriggers($this->idSite, $idContainerVersion), 'There should be no triggers in this container.');

        $idNewTag = $this->model->copyTag($this->idSite, $this->containerVersion1, $this->idTag1, $this->idSite, $idContainer);

        $this->assertCount(1, $triggerModel->getContainerTriggers($this->idSite, $idContainerVersion), 'The trigger should have been copied to the new container.');

        $tag1 = $this->model->getContainerTag($this->idSite, $this->containerVersion1, $this->idTag1);
        $newTag = $this->model->getContainerTag($this->idSite, $idContainerVersion, $idNewTag);

        // Clear the values that won't match
        $this->assertNotSame($tag1['idcontainerversion'], $newTag['idcontainerversion']);
        unset($tag1['idcontainerversion']);
        unset($newTag['idcontainerversion']);
        $this->assertCount(1, $tag1['fire_trigger_ids']);
        $this->assertCount(1, $newTag['fire_trigger_ids']);
        // Make sure that the trigger IDs are different and then clear them
        $this->assertNotSame($tag1['fire_trigger_ids'][0], $newTag['fire_trigger_ids'][0]);
        unset($tag1['fire_trigger_ids']);
        unset($newTag['fire_trigger_ids']);
        unset($tag1['idtag']);
        unset($newTag['idtag']);

        $this->assertEquals($tag1, $newTag);

        // Copy again to make sure that copying multiple times to the same container works correctly
        $idNewTag2 = $this->model->copyTag($this->idSite, $this->containerVersion1, $this->idTag1, $this->idSite, $idContainer);

        $this->assertCount(1, $triggerModel->getContainerTriggers($this->idSite, $idContainerVersion), 'The trigger should have been copied to the new container.');

        $tag1 = $this->model->getContainerTag($this->idSite, $this->containerVersion1, $this->idTag1);
        $newTag = $this->model->getContainerTag($this->idSite, $idContainerVersion, $idNewTag);
        $newTag2 = $this->model->getContainerTag($this->idSite, $idContainerVersion, $idNewTag2);

        // Make sure that the name is different and then clear it
        $this->assertNotSame($tag1['name'], $newTag2['name']);
        $this->assertNotSame($newTag['name'], $newTag2['name']);
        unset($tag1['name']);
        unset($newTag2['name']);
        $this->assertNotSame($tag1['idcontainerversion'], $newTag2['idcontainerversion']);
        unset($tag1['idcontainerversion']);
        unset($newTag2['idcontainerversion']);
        $this->assertCount(1, $tag1['fire_trigger_ids']);
        $this->assertCount(1, $newTag2['fire_trigger_ids']);
        // Make sure that the trigger IDs are different and then clear them
        $this->assertNotSame($tag1['fire_trigger_ids'][0], $newTag2['fire_trigger_ids'][0]);
        unset($tag1['fire_trigger_ids']);
        unset($newTag2['fire_trigger_ids']);
        unset($tag1['idtag']);
        unset($newTag2['idtag']);

        $this->assertEquals($tag1, $newTag2);
    }

    public function testCopyTagDifferentContainerReferencingVariables()
    {
        // Create a tag which references a variable
        $variableName = 'TestVariableToReference';
        $variableModel = StaticContainer::get(Variable::class);
        $variableModel->addContainerVariable($this->idSite, $this->containerVersion1, DataLayerVariable::ID, $variableName, ['dataLayerName' => 'myVariable'], '', []);
        $this->idTag1 = $this->addContainerTag($this->idSite, $this->containerVersion1, null, 'TagReferencingVariable', ['customHtml' => '<h2>Hello  {{' . $variableName . '}}</h2>']);

        $containerModel = StaticContainer::get(Container::class);
        $context = WebContext::ID;
        $description = 'My description';

        $idContainer = $containerModel->addContainer($this->idSite, $context, 'FooContainer', $description, 0, 0, 0);
        $container = $containerModel->getContainer($this->idSite, $idContainer);
        $idContainerVersion = $container['draft']['idcontainerversion'];

        // Update trigger to reference variable
        $tag1 = $this->model->getContainerTag($this->idSite, $this->containerVersion1, $this->idTag1);
        $this->assertCount(1, $tag1['fire_trigger_ids']);
        $triggerModel = StaticContainer::get(Trigger::class);
        $trigger = $triggerModel->getContainerTrigger($this->idSite, $this->containerVersion1, $tag1['fire_trigger_ids'][0]);
        $variableName2 = 'AnotherVariableToReference';
        $variableModel->addContainerVariable($this->idSite, $this->containerVersion1, DataLayerVariable::ID, $variableName2, ['dataLayerName' => 'myVariable'], '', []);
        $conditions = [['comparison' => 'equals', 'actual' => $variableName2, 'expected' => 'someValue']]   ;
        $triggerModel->updateContainerTrigger($this->idSite, $this->containerVersion1, $tag1['fire_trigger_ids'][0], $trigger['name'], $trigger['parameters'], $conditions, $trigger['description']);

        $this->assertCount(0, $variableModel->getContainerVariables($this->idSite, $idContainerVersion), 'There should be no variables in the container.');

        $idNewTag = $this->model->copyTag($this->idSite, $this->containerVersion1, $this->idTag1, $this->idSite, $idContainer);

        $this->assertCount(2, $variableModel->getContainerVariables($this->idSite, $idContainerVersion), 'The variables should have been copied to the new container.');

        $newTag = $this->model->getContainerTag($this->idSite, $idContainerVersion, $idNewTag);

        // Clear the values that won't match
        $this->assertNotSame($tag1['idcontainerversion'], $newTag['idcontainerversion']);
        unset($tag1['idcontainerversion']);
        unset($newTag['idcontainerversion']);
        $this->assertCount(1, $newTag['fire_trigger_ids']);
        // Make sure that the trigger IDs are different and then clear them
        $this->assertNotSame($tag1['fire_trigger_ids'][0], $newTag['fire_trigger_ids'][0]);
        unset($tag1['fire_trigger_ids']);
        unset($newTag['fire_trigger_ids']);
        unset($tag1['idtag']);
        unset($newTag['idtag']);

        $this->assertEquals($tag1, $newTag);
    }

    public function testCopyTagDifferentSiteRejectsReferencedCustomVariablesWithoutDestinationCapability()
    {
        $variableModel = StaticContainer::get(Variable::class);
        $variableModel->addContainerVariable(
            $this->idSite,
            $this->containerVersion1,
            CustomJsFunctionVariable::ID,
            'SourceCustomVariable',
            ['jsFunction' => 'function () { return "test"; }'],
            '',
            []
        );

        $idTag = $this->addContainerTag(
            $this->idSite,
            $this->containerVersion1,
            'CustomImage',
            'ImageTagReferencingCustomVariable',
            ['customImageSrc' => 'https://example.test/pixel.gif?value={{SourceCustomVariable}}'],
            [$this->idTrigger1]
        );

        $containerModel = StaticContainer::get(Container::class);
        $idDestinationContainer = $containerModel->addContainer($this->idSite2, WebContext::ID, 'DestinationContainer', 'desc', 0, 0, 0);

        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesView = [$this->idSite, $this->idSite2];
        FakeAccess::$idSitesCapabilities = [UseCustomTemplates::ID => [$this->idSite]];

        $this->expectException(NoAccessException::class);
        $this->expectExceptionMessage('tagmanager_use_custom_templates');

        $this->model->copyTag($this->idSite, $this->containerVersion1, $idTag, $this->idSite2, $idDestinationContainer);
    }

    public function testCopyTagDifferentSiteRejectsReferencedExistingCustomVariablesWithoutDestinationCapability()
    {
        $variableModel = StaticContainer::get(Variable::class);
        $variableModel->addContainerVariable(
            $this->idSite,
            $this->containerVersion1,
            CustomJsFunctionVariable::ID,
            'SourceCustomVariable',
            ['jsFunction' => 'function () { return "test"; }'],
            '',
            []
        );

        $idTag = $this->addContainerTag(
            $this->idSite,
            $this->containerVersion1,
            'CustomImage',
            'ImageTagReferencingExistingCustomVariable',
            ['customImageSrc' => 'https://example.test/pixel.gif?value={{SourceCustomVariable}}'],
            [$this->idTrigger1]
        );

        $containerModel = StaticContainer::get(Container::class);
        $idDestinationContainer = $containerModel->addContainer($this->idSite2, WebContext::ID, 'DestinationContainer', 'desc', 0, 0, 0);
        $destinationContainer = $containerModel->getContainer($this->idSite2, $idDestinationContainer);
        $idDestinationVersion = $destinationContainer['draft']['idcontainerversion'];

        $variableModel->addContainerVariable(
            $this->idSite2,
            $idDestinationVersion,
            CustomJsFunctionVariable::ID,
            'SourceCustomVariable',
            ['jsFunction' => 'function () { return "test"; }'],
            '',
            []
        );

        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesView = [$this->idSite, $this->idSite2];
        FakeAccess::$idSitesCapabilities = [UseCustomTemplates::ID => [$this->idSite]];

        $this->expectException(NoAccessException::class);
        $this->expectExceptionMessage('tagmanager_use_custom_templates');

        $this->model->copyTag($this->idSite, $this->containerVersion1, $idTag, $this->idSite2, $idDestinationContainer);
    }

    public function testCopyTagRejectsWriteUserWhenDestinationVersionReleasedToLive()
    {
        $containerModel = StaticContainer::get(Container::class);
        $triggerModel = StaticContainer::get(Trigger::class);

        $idContainer = $containerModel->addContainer($this->idSite, WebContext::ID, 'LiveContainer', 'desc', 0, 0, 0);
        $container = $containerModel->getContainer($this->idSite, $idContainer);
        $idLiveVersion = $container['draft']['idcontainerversion'];
        $idTrigger = $triggerModel->addContainerTrigger($this->idSite, $idLiveVersion, WindowLoadedTrigger::ID, 'LiveTrigger', [], []);
        $idTag = $this->addContainerTag($this->idSite, $idLiveVersion, null, 'LiveTag', ['customHtml' => '<script>live</script>'], [$idTrigger]);

        $containerModel->publishVersion($this->idSite, $idContainer, $idLiveVersion, 'live', 'superUserLogin');

        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesWrite = [$this->idSite];
        FakeAccess::$idSitesAdmin = [];

        $this->expectException(NoAccessException::class);
        $this->expectExceptionMessage('tagmanager_publish_live_container');

        $this->model->copyTag($this->idSite, $idLiveVersion, $idTag);
    }

    public function test_deleteContainerTag_refusesAWriteUserForAVersionThatDoesNotExist()
    {
        FakeAccess::clearAccess(false);
        FakeAccess::$identity = 'testUser';
        FakeAccess::$idSitesWrite = [$this->idSite];
        FakeAccess::$idSitesAdmin = [];

        $this->expectException(ThingNotFoundException::class);
        $this->expectExceptionCode(404);

        // no container version record exists for $this->containerVersion1
        $this->model->deleteContainerTag($this->idSite, $this->containerVersion1, $this->idTag1);
    }

    private function addContainerTag($idSite, $idContainerVersion = 5, $type = null, $name = 'MyName', $parameters = [], $fireTriggerIds = [1], $blockTriggerIds = [], $fireLimit = null, $fireDelay = 0, $priority = 9999, $startDate = null, $endDate = null, $description = '', $status = '')
    {
        if (!isset($type)) {
            $type = CustomHtmlTag::ID;
        }

        if (!isset($fireLimit)) {
            $fireLimit = Tag::FIRE_LIMIT_UNLIMITED;
        }

        if (!isset($startDate)) {
            $startDate = $this->now;
        }
        if (!isset($endDate)) {
            $endDate = $this->now;
        }

        return $this->model->addContainerTag($idSite, $idContainerVersion, $type, $name, $parameters, $fireTriggerIds, $blockTriggerIds, $fireLimit, $fireDelay, $priority, $startDate, $endDate, $description, $status);
    }

    private function updateContainerTag($idSite, $idContainerVersion, $idTag, $name = 'MyName', $parameters = [], $fireTriggerIds = [1], $blockTriggerIds = [], $fireLimit = null, $fireDelay = 0, $priority = 9999, $startDate = null, $endDate = null, $description = '')
    {
        if (!isset($fireLimit)) {
            $fireLimit = Tag::FIRE_LIMIT_UNLIMITED;
        }

        if (!isset($startDate)) {
            $startDate = $this->now;
        }
        if (!isset($endDate)) {
            $endDate = $this->now;
        }

        return $this->model->updateContainerTag($idSite, $idContainerVersion, $idTag, $name, $parameters, $fireTriggerIds, $blockTriggerIds, $fireLimit, $fireDelay, $priority, $startDate, $endDate, $description);
    }
}
