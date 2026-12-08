<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\Commands;

use Piwik\Container\StaticContainer;
use Piwik\Plugin\ConsoleCommand;
use Piwik\Plugins\TagManager\ConsentExemptionCookieNotice;

/**
 * Runs the 6.1.0-b3 update step: records when the consent-exemption option stopped turning
 * cookies off, if a container needs reviewing. Running it again keeps the recorded date while it
 * exists; once it has been forgotten (nothing left to review), it records the current date, so run
 * it only as part of the update.
 *
 * @internal
 */
class RecordConsentExemptionCookiesUpdate extends ConsoleCommand
{
    public const NAME = 'tagmanager:record-consent-exemption-cookies-update';

    protected function configure()
    {
        $this->setName(self::NAME);
        $this->setDescription('Records when the consent-exemption option stopped turning cookies off, so the container pages warn about the containers to review. Part of the 6.1.0-b3 update: not meant to be run again later');
    }

    protected function doExecute(): int
    {
        StaticContainer::get(ConsentExemptionCookieNotice::class)->recordUpdate();

        $this->getOutput()->writeln('<info>Done</info>');

        return self::SUCCESS;
    }
}
