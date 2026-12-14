<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\API;

use Piwik\API\Request;
use Piwik\Common;
use Piwik\Piwik;
use Piwik\Plugins\TagManager\Exception\EntityRecursionException;
use Piwik\Plugins\TagManager\Input\AccessValidator;
use Piwik\Plugins\TagManager\Model\Container;
use Piwik\Plugins\TagManager\Model\Tag;
use Piwik\Plugins\TagManager\Model\Trigger;
use Piwik\Plugins\TagManager\Model\Variable;
use Exception;
use Piwik\Plugins\TagManager\Template\Tag\TagsProvider;
use Piwik\Plugins\TagManager\Template\Trigger\TriggersProvider;
use Piwik\Plugins\TagManager\Template\Variable\VariablesProvider;

class Import
{
    /**
     * The content comes from an imported file
     */
    public const SOURCE_FILE = 'file';

    /**
     * The content is a copy of a container's draft, eg when creating a version
     */
    public const SOURCE_DRAFT = 'draft';

    /**
     * The content is a copy of a container version other than the draft, when a version is created from it
     */
    public const SOURCE_VERSION = 'version';

    /**
     * The content is the draft that is restored after an import failed. Names used more than once are made unique
     * instead of stopping, so nothing that came after them gets lost.
     */
    public const SOURCE_DRAFT_RESTORE = 'draftRestore';

    /**
     * @var Tag
     */
    private $tags;

    /**
     * @var Trigger
     */
    private $triggers;

    /**
     * @var Variable
     */
    private $variables;

    /**
     * @var TagsProvider
     */
    private $tagsProvider;

    /**
     * @var TriggersProvider
     */
    private $triggersProvider;

    /**
     * @var VariablesProvider
     */
    private $variablesProvider;

    /**
     * @var Container
     */
    private $containers;

    /**
     * @var AccessValidator
     */
    private $accessValidator;

    public function __construct(Tag $tags, Trigger $triggers, Variable $variables, Container $containers, AccessValidator $accessValidator, TagsProvider $tagsProvider, TriggersProvider $triggersProvider, VariablesProvider $variablesProvider)
    {
        $this->tags = $tags;
        $this->triggers = $triggers;
        $this->variables = $variables;
        $this->containers = $containers;
        $this->accessValidator = $accessValidator;
        $this->tagsProvider = $tagsProvider;
        $this->triggersProvider = $triggersProvider;
        $this->variablesProvider = $variablesProvider;
    }

    /**
     * @param string $source Where the content comes from, one of the SOURCE_* constants
     */
    public function checkImportContainerIsPossible($exportedContainerVersion, $idSite, $idContainer, string $source = self::SOURCE_FILE)
    {
        if (
            !isset($exportedContainerVersion['tags'])
            || !isset($exportedContainerVersion['triggers'])
            || !isset($exportedContainerVersion['variables'])
            || !isset($exportedContainerVersion['context'])
        ) {
            throw new Exception(Piwik::translate('TagManager_ErrorContainerVersionImportIncomplete'));
        }

        $container = $this->containers->getContainer($idSite, $idContainer);

        if ($container['context'] !== $exportedContainerVersion['context']) {
            $message = sprintf(Piwik::translate('TagManager_ErrorContainerVersionImportWrongContext', array($container['context'], $exportedContainerVersion['context'])));
            throw new Exception($message);
        }

        $this->checkTypesAreAvailable($exportedContainerVersion, 'TagManager_ErrorImportTypeNotAvailable');
        if ($source !== self::SOURCE_DRAFT_RESTORE) {
            $this->checkNamesAreUnique($exportedContainerVersion, $source);
        }

        foreach ($exportedContainerVersion['tags'] as $tag) {
            $this->tagsProvider->checkIsValidTag($tag['type']);

            if ($this->tagsProvider->isCustomTemplate($tag['type'])) {
                $this->accessValidator->checkUseCustomTemplatesCapability($idSite);
            }
        }

        foreach ($exportedContainerVersion['triggers'] as $trigger) {
            $this->triggersProvider->checkIsValidTrigger($trigger['type']);

            if ($this->triggersProvider->isCustomTemplate($trigger['type'])) {
                $this->accessValidator->checkUseCustomTemplatesCapability($idSite);
            }
        }

        foreach ($exportedContainerVersion['variables'] as $variable) {
            $this->variablesProvider->checkIsValidVariable($variable['type']);

            if ($this->variablesProvider->isCustomTemplate($variable['type'])) {
                $this->accessValidator->checkUseCustomTemplatesCapability($idSite);
            }
        }
    }

    /**
     * A type is not available for example when the plugin that provides it is no longer active, or when it is disabled
     * in the configuration. We list all affected entities in one message so the user knows which ones to delete.
     * Creating a version uses its own message, as the entities are already in the container, unlike in an import.
     */
    public function checkVersionTypesAreAvailable($exportedContainerVersion)
    {
        $this->checkTypesAreAvailable($exportedContainerVersion, 'TagManager_ErrorTypeNotAvailable');
    }

    private function checkTypesAreAvailable($exportedContainerVersion, $errorTranslationKey)
    {
        $unavailable = [];

        foreach ($exportedContainerVersion['tags'] as $tag) {
            if (!$this->tagsProvider->getTag($tag['type'])) {
                $unavailable[] = Piwik::translate('TagManager_ErrorTypeNotAvailableTag', $tag['name']);
            }
        }

        foreach ($exportedContainerVersion['triggers'] as $trigger) {
            if (!$this->triggersProvider->getTrigger($trigger['type'])) {
                $unavailable[] = Piwik::translate('TagManager_ErrorTypeNotAvailableTrigger', $trigger['name']);
            }
        }

        foreach ($exportedContainerVersion['variables'] as $variable) {
            if (!$this->variablesProvider->getVariable($variable['type'])) {
                $unavailable[] = Piwik::translate('TagManager_ErrorTypeNotAvailableVariable', $variable['name']);
            }
        }

        if (!empty($unavailable)) {
            throw new Exception(Piwik::translate($errorTranslationKey, implode(', ', $unavailable)));
        }
    }

    /**
     * Each tag, trigger and variable is added under its name, and adding one whose name is already used in the
     * version fails. We check this upfront, so a version does not end up with only part of its entities. A container
     * version can contain duplicate names, for example after restoring an older version, and we list them all so the
     * user knows which ones to rename or delete.
     */
    private function checkNamesAreUnique($exportedContainerVersion, string $source)
    {
        $duplicates = array_merge(
            $this->getDuplicateNames($exportedContainerVersion['tags'], 'TagManager_NamedTag'),
            $this->getDuplicateNames($exportedContainerVersion['triggers'], 'TagManager_NamedTrigger'),
            $this->getDuplicateNames($exportedContainerVersion['variables'], 'TagManager_NamedVariable')
        );

        if (!empty($duplicates)) {
            throw new Exception(Piwik::translate($this->getDuplicateNamesTranslationKey($source), implode(', ', $duplicates)));
        }
    }

    private function getDuplicateNamesTranslationKey(string $source): string
    {
        switch ($source) {
            case self::SOURCE_FILE:
                return 'TagManager_ErrorNamesUsedMoreThanOnce';
            case self::SOURCE_VERSION:
                return 'TagManager_ErrorNamesUsedMoreThanOnceInVersion';
            default:
                return 'TagManager_ErrorNamesUsedMoreThanOnceInDraft';
        }
    }

    private function getDuplicateNames(array $entities, string $itemTranslationKey): array
    {
        $countByName = array_count_values(array_map([$this, 'getNameAsSaved'], array_column($entities, 'name')));

        $duplicates = [];
        foreach ($countByName as $name => $count) {
            if ($count > 1) {
                $duplicates[] = Piwik::translate($itemTranslationKey, (string) $name);
            }
        }

        return $duplicates;
    }

    public function checkCanReplaceExistingEntities($idSite, $idContainerVersion)
    {
        $this->checkReplacingEntitiesIsPossible(
            $idSite,
            $this->tags->getContainerTags($idSite, $idContainerVersion),
            $this->triggers->getContainerTriggers($idSite, $idContainerVersion),
            $this->variables->getContainerVariables($idSite, $idContainerVersion)
        );
    }

    /**
     * An import replaces the entire content of the given container version. Removing an existing custom template
     * entity requires the same capability as removing it through the regular delete API, otherwise a user without
     * that capability could delete a protected entity by importing a version that simply omits it.
     */
    private function checkReplacingEntitiesIsPossible($idSite, array $tags, array $triggers, array $variables)
    {
        foreach ($tags as $tag) {
            if ($this->tagsProvider->isCustomTemplate($tag['type'])) {
                $this->accessValidator->checkUseCustomTemplatesCapability($idSite);
                return;
            }
        }

        foreach ($triggers as $trigger) {
            if ($this->triggersProvider->isCustomTemplate($trigger['type'])) {
                $this->accessValidator->checkUseCustomTemplatesCapability($idSite);
                return;
            }
        }

        foreach ($variables as $variable) {
            if ($this->variablesProvider->isCustomTemplate($variable['type'])) {
                $this->accessValidator->checkUseCustomTemplatesCapability($idSite);
                return;
            }
        }
    }

    /**
     * @param string $source Where the content comes from, one of the SOURCE_* constants
     * @return string[] The items that got a new name because their name was already used, only when restoring a draft
     */
    public function importContainerVersion($exportedContainerVersion, $idSite, $idContainer, $idContainerVersion, string $source = self::SOURCE_FILE): array
    {
        // the entities are replaced as part of the import, so they are not logged as activities of their own
        return CompositeOperation::run(function () use ($exportedContainerVersion, $idSite, $idContainer, $idContainerVersion, $source) {
            return $this->doImportContainerVersion($exportedContainerVersion, $idSite, $idContainer, $idContainerVersion, $source);
        });
    }

    private function doImportContainerVersion($exportedContainerVersion, $idSite, $idContainer, $idContainerVersion, string $source): array
    {
        $this->checkImportContainerIsPossible($exportedContainerVersion, $idSite, $idContainer, $source);

        $existingTags = $this->tags->getContainerTags($idSite, $idContainerVersion);
        $existingTriggers = $this->triggers->getContainerTriggers($idSite, $idContainerVersion);
        $existingVariables = $this->variables->getContainerVariables($idSite, $idContainerVersion);

        $this->checkReplacingEntitiesIsPossible($idSite, $existingTags, $existingTriggers, $existingVariables);

        foreach ($existingTags as $tag) {
            $this->tags->deleteContainerTag($idSite, $idContainerVersion, $tag['idtag']);
        }

        foreach ($existingTriggers as $trigger) {
            $this->triggers->deleteContainerTrigger($idSite, $idContainerVersion, $trigger['idtrigger'], true);
        }

        foreach ($existingVariables as $variable) {
            $this->variables->deleteContainerVariable($idSite, $idContainerVersion, $variable['idvariable'], true);
        }

        $ecv = $exportedContainerVersion;
        $renamed = [];

        foreach ($ecv['variables'] as $variable) {
            $name = $this->getNameToAdd($this->variables, 'TagManager_NamedVariable', $source, $idSite, $idContainerVersion, $variable['name'], $renamed);
            // a name read from the database is saved as it is; one from a file, or a new unique name, as the API saves
            // a name that is typed in
            if ($source === self::SOURCE_FILE || $name !== $variable['name']) {
                $name = $this->getNameAsSaved($name);
            }

            try {
                Request::processRequest('TagManager.addContainerVariable', array(
                    'idSite' => $idSite,
                    'idContainer' => $idContainer,
                    'idContainerVersion' => $idContainerVersion,
                    'type' => $variable['type'],
                    // encoded, as the API decodes entities, trims and URL-decodes a variable name
                    'name' => rawurlencode($name),
                    'description' => $variable['description'],
                    'parameters' => $this->getValuesToAdd($variable['parameters'], $source),
                    'defaultValue' => $variable['default_value'],
                    'lookupTable' => $this->getValuesToAdd($variable['lookup_table'], $source),
                ));
            } catch (EntityRecursionException $e) {
                throw new \Exception(Piwik::translate('TagManager_EntityRecursionExceptionForVariable', array($variable['name'] . '(' . $variable['type'] . ')')));
            }
        }

        $idTriggerMapping = array();
        foreach ($ecv['triggers'] as $trigger) {
            $name = $this->getNameToAdd($this->triggers, 'TagManager_NamedTrigger', $source, $idSite, $idContainerVersion, $trigger['name'], $renamed);

            $idTrigger = Request::processRequest('TagManager.addContainerTrigger', array(
                'idSite' => $idSite,
                'idContainer' => $idContainer,
                'idContainerVersion' => $idContainerVersion,
                'type' => $trigger['type'],
                'name' => $name,
                'description' => $trigger['description'],
                'parameters' => $this->getValuesToAdd($trigger['parameters'], $source),
                'conditions' => $this->getValuesToAdd($trigger['conditions'], $source),
            ));

            $idTriggerMapping[$trigger['idtrigger']] = $idTrigger;
        }

        foreach ($ecv['tags'] as $tag) {
            $fireTriggerIds = array();
            if (!empty($tag['fire_trigger_ids'])) {
                foreach ($tag['fire_trigger_ids'] as $triggerId) {
                    if (isset($idTriggerMapping[$triggerId])) {
                        $fireTriggerIds[] = $idTriggerMapping[$triggerId];
                    }
                }
            }
            $blockTriggerIds = array();
            if (!empty($tag['block_trigger_ids'])) {
                foreach ($tag['block_trigger_ids'] as $triggerId) {
                    if (isset($idTriggerMapping[$triggerId])) {
                        $blockTriggerIds[] = $idTriggerMapping[$triggerId];
                    }
                }
            }

            $name = $this->getNameToAdd($this->tags, 'TagManager_NamedTag', $source, $idSite, $idContainerVersion, $tag['name'], $renamed);

            Request::processRequest('TagManager.addContainerTag', array(
                'idSite' => $idSite,
                'idContainer' => $idContainer,
                'idContainerVersion' => $idContainerVersion,
                'type' => $tag['type'],
                'name' => $name,
                'description' => $tag['description'],
                'parameters' => $this->getValuesToAdd($tag['parameters'], $source),
                'fireTriggerIds' => $fireTriggerIds,
                'blockTriggerIds' => $blockTriggerIds,
                'fireLimit' => $tag['fire_limit'],
                'fireDelay' => $tag['fire_delay'],
                'priority' => $tag['priority'],
                'startDate' => $tag['start_date'],
                'status' => $tag['status'] ?? '',
                'endDate' => $tag['end_date'],
            ));
        }

        return $renamed;
    }

    /**
     * The upfront check compares names exactly, but the database may consider names equal that differ, for example
     * only in case or in trailing spaces, depending on its collation. So we ask the database before adding each one.
     * When restoring a draft, a name that is already used gets a number added, so the rest of the draft is restored
     * too. Otherwise we name the item, so the user knows which one to change.
     *
     * @param Tag|Trigger|Variable $model
     * @param string[] $renamed
     */
    private function getNameToAdd($model, string $itemTranslationKey, string $source, $idSite, $idContainerVersion, string $name, array &$renamed): string
    {
        $savedName = $this->getNameAsSaved($name);
        $uniqueName = $model->makeNameUnique((int) $idSite, (int) $idContainerVersion, $savedName);
        if ($uniqueName === $savedName) {
            return $name;
        }

        if ($source === self::SOURCE_DRAFT_RESTORE) {
            $renamed[] = Piwik::translate($itemTranslationKey, $uniqueName);
            // encoded, as the API decodes the name again, so it is saved exactly as $uniqueName
            return htmlspecialchars($uniqueName, ENT_QUOTES);
        }

        $item = Piwik::translate($itemTranslationKey, $savedName);
        throw new Exception(Piwik::translate($this->getDuplicateNamesTranslationKey($source), $item));
    }

    /**
     * The API decodes HTML entities in parameters, conditions and lookup tables, as it expects them from a request,
     * which encodes them. A value read from the database is encoded, so it is saved exactly as it is, as its name is
     * and as a reference to a variable has to be to keep matching that name.
     *
     * @param mixed $values
     * @return mixed
     */
    private function getValuesToAdd($values, string $source)
    {
        if ($source === self::SOURCE_FILE) {
            return $values;
        }
        if (is_string($values)) {
            return htmlspecialchars($values, Common::HTML_ENCODING_QUOTE_STYLE, 'UTF-8');
        }
        if (is_array($values)) {
            foreach ($values as $key => $value) {
                $values[$key] = $this->getValuesToAdd($value, $source);
            }
        }
        return $values;
    }

    /**
     * The API saves a name trimmed and with HTML entities such as &quot; decoded, eg in API::addContainerTag(), so
     * names that only differ in these are the same name once saved.
     */
    private function getNameAsSaved($name): string
    {
        return trim(htmlspecialchars_decode((string) $name, ENT_QUOTES));
    }
}
