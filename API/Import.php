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

    public function checkImportContainerIsPossible($exportedContainerVersion, $idSite, $idContainer)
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
     * @param bool $namesAsStored whether the names and values were read from the database, so they are saved exactly
     *                            as they are
     */
    public function importContainerVersion($exportedContainerVersion, $idSite, $idContainer, $idContainerVersion, bool $namesAsStored = false)
    {
        // the entities are replaced as part of the import, so they are not logged as activities of their own
        CompositeOperation::run(function () use ($exportedContainerVersion, $idSite, $idContainer, $idContainerVersion, $namesAsStored) {
            $this->doImportContainerVersion($exportedContainerVersion, $idSite, $idContainer, $idContainerVersion, $namesAsStored);
        });
    }

    private function doImportContainerVersion($exportedContainerVersion, $idSite, $idContainer, $idContainerVersion, bool $namesAsStored): void
    {
        $this->checkImportContainerIsPossible($exportedContainerVersion, $idSite, $idContainer);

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

        foreach ($ecv['variables'] as $variable) {
            // a name read from the database is saved as it is; one from a file as the API saves a name that is typed in
            $name = $namesAsStored ? (string) $variable['name'] : trim(htmlspecialchars_decode((string) $variable['name'], ENT_QUOTES));

            try {
                Request::processRequest('TagManager.addContainerVariable', array(
                    'idSite' => $idSite,
                    'idContainer' => $idContainer,
                    'idContainerVersion' => $idContainerVersion,
                    'type' => $variable['type'],
                    // encoded, as the API decodes entities, trims and URL-decodes a variable name
                    'name' => rawurlencode($name),
                    'description' => $variable['description'],
                    'parameters' => $this->getValuesToAdd($variable['parameters'], $namesAsStored),
                    'defaultValue' => $variable['default_value'],
                    'lookupTable' => $this->getValuesToAdd($variable['lookup_table'], $namesAsStored),
                ));
            } catch (EntityRecursionException $e) {
                throw new \Exception(Piwik::translate('TagManager_EntityRecursionExceptionForVariable', array($variable['name'] . '(' . $variable['type'] . ')')));
            }
        }

        $idTriggerMapping = array();
        foreach ($ecv['triggers'] as $trigger) {
            $idTrigger = Request::processRequest('TagManager.addContainerTrigger', array(
                'idSite' => $idSite,
                'idContainer' => $idContainer,
                'idContainerVersion' => $idContainerVersion,
                'type' => $trigger['type'],
                'name' => $trigger['name'],
                'description' => $trigger['description'],
                'parameters' => $this->getValuesToAdd($trigger['parameters'], $namesAsStored),
                'conditions' => $this->getValuesToAdd($trigger['conditions'], $namesAsStored),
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

            Request::processRequest('TagManager.addContainerTag', array(
                'idSite' => $idSite,
                'idContainer' => $idContainer,
                'idContainerVersion' => $idContainerVersion,
                'type' => $tag['type'],
                'name' => $tag['name'],
                'description' => $tag['description'],
                'parameters' => $this->getValuesToAdd($tag['parameters'], $namesAsStored),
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
    }

    /**
     * The API decodes HTML entities in parameters, conditions and lookup tables, as it expects them from a request,
     * which encodes them. A value read from the database is encoded, so it is saved exactly as it is, as its name is
     * and as a reference to a variable has to be to keep matching that name.
     *
     * @param mixed $values
     * @return mixed
     */
    private function getValuesToAdd($values, bool $asStored)
    {
        if (!$asStored) {
            return $values;
        }
        if (is_string($values)) {
            return htmlspecialchars($values, Common::HTML_ENCODING_QUOTE_STYLE, 'UTF-8');
        }
        if (is_array($values)) {
            foreach ($values as $key => $value) {
                $values[$key] = $this->getValuesToAdd($value, $asStored);
            }
        }
        return $values;
    }
}
