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
use Piwik\Plugins\TagManager\ConsentExemptionCookieNotice;
use Piwik\Plugins\TagManager\Dao\VariablesDao;
use Piwik\Plugins\TagManager\Model\Environment;
use Piwik\Plugins\TagManager\Template\Variable\MatomoConfigurationVariable;
use Piwik\Plugins\TagManager\tests\Framework\TestCase\IntegrationTestCase;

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

    private const ID_SITE = 1;
    private const ID_CONTAINER_VERSION = 5;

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

        $this->variablesDao = StaticContainer::get(VariablesDao::class);
        $this->notice = StaticContainer::get(ConsentExemptionCookieNotice::class);
        Option::set(ConsentExemptionCookieNotice::OPTION_UPDATED_AT, self::UPDATED_AT);
    }

    public function test_listsAVariablePublishedBeforeTheUpdateWithTheOptionAndNoCookieOption()
    {
        $this->addMatomoConfiguration('Matomo config', ['requireConsentForRestrictedData' => true]);

        $this->assertSame(['Matomo config'], $this->getVariablesToReview(self::BEFORE_UPDATE));
    }

    public function test_listsEachAffectedVariableOnce()
    {
        $this->addMatomoConfiguration('First', ['requireConsentForRestrictedData' => true]);
        $this->addMatomoConfiguration('Second', ['requireConsentForRestrictedData' => true]);

        $this->assertSame(['First', 'Second'], $this->notice->getVariablesToReview(self::ID_SITE, [
            $this->release(Environment::ENVIRONMENT_LIVE, self::BEFORE_UPDATE),
            $this->release('staging', self::BEFORE_UPDATE),
        ]));
    }

    /**
     * @dataProvider getParametersNotSettingCookiesWithoutConsent
     */
    public function test_ignoresAVariableThatDoesNotSetCookiesWithoutConsent(array $parameters)
    {
        $this->addMatomoConfiguration('Matomo config', $parameters);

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
        $this->addMatomoConfiguration('Matomo config', ['requireConsentForRestrictedData' => true]);

        $this->assertSame([], $this->getVariablesToReview(self::AFTER_UPDATE));
    }

    public function test_ignoresThePreviewRelease()
    {
        $this->addMatomoConfiguration('Matomo config', ['requireConsentForRestrictedData' => true]);

        $this->assertSame([], $this->notice->getVariablesToReview(self::ID_SITE, [
            $this->release(Environment::ENVIRONMENT_PREVIEW, self::BEFORE_UPDATE),
        ]));
    }

    public function test_ignoresOtherVariableTypes()
    {
        $this->variablesDao->createVariable(self::ID_SITE, self::ID_CONTAINER_VERSION, 'Constant', 'Constant', ['requireConsentForRestrictedData' => true], false, [], self::BEFORE_UPDATE);

        $this->assertSame([], $this->getVariablesToReview(self::BEFORE_UPDATE));
    }

    public function test_listsNothingWhenTheUpdateDidNotRun()
    {
        Option::delete(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);
        $this->addMatomoConfiguration('Matomo config', ['requireConsentForRestrictedData' => true]);

        $this->assertSame([], $this->getVariablesToReview(self::BEFORE_UPDATE));
    }

    public function test_recordUpdate_storesTheCurrentTime()
    {
        Option::delete(ConsentExemptionCookieNotice::OPTION_UPDATED_AT);

        $this->notice->recordUpdate();

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', Option::get(ConsentExemptionCookieNotice::OPTION_UPDATED_AT));
    }

    private function addMatomoConfiguration(string $name, array $parameters): void
    {
        $this->variablesDao->createVariable(self::ID_SITE, self::ID_CONTAINER_VERSION, MatomoConfigurationVariable::ID, $name, $parameters, false, [], self::BEFORE_UPDATE);
    }

    private function getVariablesToReview(string $releaseDate): array
    {
        return $this->notice->getVariablesToReview(self::ID_SITE, [$this->release(Environment::ENVIRONMENT_LIVE, $releaseDate)]);
    }

    private function release(string $environment, string $releaseDate): array
    {
        return ['environment' => $environment, 'release_date' => $releaseDate, 'idcontainerversion' => self::ID_CONTAINER_VERSION];
    }
}
