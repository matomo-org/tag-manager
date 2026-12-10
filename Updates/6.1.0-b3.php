<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 *
 */

namespace Piwik\Plugins\TagManager;

use Piwik\Container\StaticContainer;
use Piwik\Plugins\TagManager\Commands\RecordConsentExemptionCookiesUpdate;
use Piwik\Updater;
use Piwik\Updater\Migration;
use Piwik\Updater\Migration\Custom as CustomMigration;
use Piwik\Updates as PiwikUpdates;

class Updates_6_1_0_b3 extends PiwikUpdates
{
    /**
     * @return Migration[]
     */
    public function getMigrations(Updater $updater)
    {
        // Containers saved before now were saved while the consent-exemption option still turned
        // cookies off: the container pages warn about those that now set cookies.
        return [
            new CustomMigration(function () {
                StaticContainer::get(ConsentExemptionCookieNotice::class)->recordUpdate();
            }, './console ' . RecordConsentExemptionCookiesUpdate::NAME),
        ];
    }

    public function doUpdate(Updater $updater): void
    {
        $updater->executeMigrations(__FILE__, $this->getMigrations($updater));
    }
}
