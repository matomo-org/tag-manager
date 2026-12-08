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
use Piwik\Updates as PiwikUpdates;

class Updates_6_1_0_b3 extends PiwikUpdates
{
    public function doUpdate(Updater $updater): void
    {
        // Versions published before now were saved while the consent-exemption option still
        // turned cookies off: the container pages warn about those that now set cookies.
        StaticContainer::get(ConsentExemptionCookieNotice::class)->recordUpdate();
    }
}
