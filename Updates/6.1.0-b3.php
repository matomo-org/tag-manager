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
        // Versions created before now were saved while the consent-exemption option still turned
        // cookies off: the container pages warn about those that now set cookies.
        return [
            new CustomMigration(
                [StaticContainer::get(ConsentExemptionCookieNotice::class), 'recordUpdate'],
                '# Record when the consent-exemption option stopped turning cookies off, if a Tag Manager version needs reviewing'
            ),
        ];
    }

    public function doUpdate(Updater $updater): void
    {
        $updater->executeMigrations(__FILE__, $this->getMigrations($updater));
    }
}
