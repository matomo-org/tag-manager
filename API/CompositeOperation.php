<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\API;

/**
 * Marks the operations that build a container out of several entities, such as creating the default container or
 * importing a container version, so the entities they add or remove are not logged as activities of their own
 *
 * @internal
 */
final class CompositeOperation
{
    /**
     * @var int
     */
    private static $depth = 0;

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public static function run(callable $operation)
    {
        ++self::$depth;

        try {
            return $operation();
        } finally {
            --self::$depth;
        }
    }

    public static function isRunning(): bool
    {
        return self::$depth > 0;
    }
}
