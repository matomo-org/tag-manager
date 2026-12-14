<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\TagManager\Dao;

use Piwik\Common;
use Piwik\Db;
use Piwik\DbHelper;
use Piwik\Piwik;
use Exception;
use Piwik\Plugins\TagManager\Input\Description;
use Piwik\Plugins\TagManager\Input\Name;

class VariablesDao extends BaseDao implements TagManagerDao
{
    protected $table = 'tagmanager_variable';

    public function install()
    {
        DbHelper::createTable($this->table, "
                  `idvariable` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `idcontainerversion` BIGINT UNSIGNED NOT NULL,
                  `idsite` int(11) UNSIGNED NOT NULL,
                  `type` VARCHAR(50) NOT NULL,
                  `name` VARCHAR(" . Name::MAX_LENGTH . ") NOT NULL,
                  `description` VARCHAR(" . Description::MAX_LENGTH . ") NOT NULL,
                  `status` VARCHAR(10) NOT NULL,
                  `parameters` MEDIUMTEXT NOT NULL DEFAULT '',
                  `lookup_table` MEDIUMTEXT NOT NULL DEFAULT '',
                  `default_value` TEXT NULL,
                  `created_date` DATETIME NOT NULL,
                  `updated_date` DATETIME NOT NULL,
                  `deleted_date` DATETIME NULL,
                  PRIMARY KEY(`idvariable`), KEY (`idsite`, `idcontainerversion`)");
        // we cannot set a unique key on (`idsite`, `idcontainerversion`, `name`) because we soft delete tags and want to make sure names can be used again after deleting an entry
    }

    private function isNameInUse($idSite, $idContainerVersion, $name, $exceptIdVariable = null)
    {
        $sql = sprintf("SELECT idvariable FROM %s WHERE idsite = ? AND idcontainerversion = ? AND `name` = ? AND status = ?", $this->tablePrefixed);
        $bind = array($idSite, $idContainerVersion, $name, self::STATUS_ACTIVE);

        if (!empty($exceptIdVariable)) {
            $sql .= ' AND idvariable != ?';
            $bind[] = $exceptIdVariable;
        }

        $idSite = Db::fetchOne($sql, $bind);
        return !empty($idSite);
    }

    public function createVariable($idSite, $idContainerVersion, $type, $name, $parameters, $defaultValue, $lookupTable, $createdDate, $description = '')
    {
        if ($this->isNameInUse($idSite, $idContainerVersion, $name)) {
            throw new Exception(Piwik::translate('TagManager_ErrorNameDuplicate'));
        }

        $values = array(
            'idsite' => $idSite,
            'idcontainerversion' => $idContainerVersion,
            'status' => self::STATUS_ACTIVE,
            'type' => $type,
            'name' => $name,
            'description' => $description,
            'parameters' => $parameters,
            'lookup_table' => $lookupTable,
            'default_value' => $defaultValue,
            'created_date' => $createdDate,
            'updated_date' => $createdDate,
        );

        $values = $this->encodeFieldsWhereNeeded($values);

        return $this->insertRecord($values);
    }

    public function updateVariableColumns($idSite, $idContainerVersion, $idVariable, $columns)
    {
        $columns = $this->encodeFieldsWhereNeeded($columns);

        if (!empty($columns)) {
            if (isset($columns['name']) && $this->isNameInUse($idSite, $idContainerVersion, $columns['name'], $idVariable)) {
                throw new Exception(Piwik::translate('TagManager_ErrorNameDuplicate'));
            }

            $this->updateEntity($columns, ['idsite' => (int)$idSite, 'idcontainerversion' => (int)$idContainerVersion, 'idvariable' => (int)$idVariable]);
        }
    }

    private function encodeFieldsWhereNeeded($columns)
    {
        if (!empty($columns['parameters'])) {
            $columns['parameters'] = json_encode($columns['parameters']);
        } elseif (isset($columns['parameters'])) {
            $columns['parameters'] = '';
        }

        if (!empty($columns['lookup_table'])) {
            $columns['lookup_table'] = json_encode($columns['lookup_table']);
        } elseif (isset($columns['lookup_table'])) {
            $columns['lookup_table'] = '';
        }

        return $columns;
    }

    public function getAllVariables()
    {
        $variables = Db::fetchAll('SELECT * FROM ' . $this->tablePrefixed . ' ORDER BY idvariable ASC');
        return $this->enrichVariables($variables);
    }

    /**
     * @param int $idSite
     * @param int $idContainerVersion
     * @return array
     */
    public function getContainerVariables($idSite, $idContainerVersion)
    {
        $bind = array(self::STATUS_ACTIVE, $idSite, $idContainerVersion);

        $table = $this->tablePrefixed;
        $variables = Db::fetchAll("SELECT * FROM $table WHERE status = ? AND idsite = ? and idcontainerversion = ? ORDER BY created_date ASC", $bind);

        return $this->enrichVariables($variables);
    }

    /**
     * Variables of a type whose stored parameters set a boolean parameter to true, saved before a date
     * in a container: those of the versions released outside an environment and created before the
     * date, and those of the draft last saved before it.
     *
     * @return array<int, array<string, mixed>> In the order the variables were created. A variable is
     *         listed once per release of its version.
     */
    public function getContainerVariablesSavedBefore(int $idSite, string $idContainer, string $type, string $trueParameter, string $savedBefore, string $excludedEnvironment): array
    {
        $versionsTable = Common::prefixTable('tagmanager_container_version');
        $columns = 'v.idvariable, v.idsite, v.idcontainerversion, v.name, v.parameters, v.created_date';
        $variableFilter = 'v.status = ? AND v.type = ? AND v.parameters LIKE ?';
        $variableBind = [self::STATUS_ACTIVE, $type, $this->getTrueParameterPattern($trueParameter)];

        $sql = sprintf(
            '(SELECT %1$s FROM %2$s r
               INNER JOIN %3$s cv ON cv.idsite = r.idsite AND cv.idcontainerversion = r.idcontainerversion
               INNER JOIN %4$s v ON v.idsite = r.idsite AND v.idcontainerversion = r.idcontainerversion
              WHERE r.idsite = ? AND r.idcontainer = ? AND r.status = ? AND r.environment <> ?
                AND cv.status = ? AND cv.revision > 0 AND cv.created_date < ? AND %5$s)
             UNION ALL
             (SELECT %1$s FROM %3$s cv
               INNER JOIN %4$s v ON v.idsite = cv.idsite AND v.idcontainerversion = cv.idcontainerversion
              WHERE cv.idsite = ? AND cv.idcontainer = ? AND cv.status = ? AND cv.revision = 0
                AND v.updated_date < ? AND %5$s)
             ORDER BY created_date ASC',
            $columns,
            Common::prefixTable('tagmanager_container_release'),
            $versionsTable,
            $this->tablePrefixed,
            $variableFilter
        );
        $bind = array_merge(
            [$idSite, $idContainer, self::STATUS_ACTIVE, $excludedEnvironment, self::STATUS_ACTIVE, $savedBefore],
            $variableBind,
            [$idSite, $idContainer, self::STATUS_ACTIVE, $savedBefore],
            $variableBind
        );

        return $this->enrichVariables(Db::fetchAll($sql, $bind));
    }

    /**
     * Variables of a type whose stored parameters set a boolean parameter to true, saved before a date
     * in any container still in use: in a version created before the date, or in a draft last saved
     * before it. Read in batches, by increasing id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getVariablesSavedBefore(string $type, string $trueParameter, string $savedBefore, int $afterIdVariable, int $limit): array
    {
        $sql = sprintf(
            'SELECT v.idvariable, v.idsite, v.idcontainerversion, v.name, v.parameters FROM %s cv
             INNER JOIN %s c ON c.idsite = cv.idsite AND c.idcontainer = cv.idcontainer
             INNER JOIN %s v ON v.idsite = cv.idsite AND v.idcontainerversion = cv.idcontainerversion
             WHERE c.status = ? AND cv.status = ?
               AND ((cv.revision > 0 AND cv.created_date < ?) OR (cv.revision = 0 AND v.updated_date < ?))
               AND v.status = ? AND v.type = ? AND v.parameters LIKE ? AND v.idvariable > ?
             ORDER BY v.idvariable ASC
             LIMIT %d',
            Common::prefixTable('tagmanager_container_version'),
            Common::prefixTable('tagmanager_container'),
            $this->tablePrefixed,
            $limit
        );
        $bind = [
            self::STATUS_ACTIVE, self::STATUS_ACTIVE, $savedBefore, $savedBefore,
            self::STATUS_ACTIVE, $type, $this->getTrueParameterPattern($trueParameter), $afterIdVariable,
        ];

        return $this->enrichVariables(Db::fetchAll($sql, $bind));
    }

    private function getTrueParameterPattern(string $parameter): string
    {
        // parameters are stored with json_encode(), which writes a boolean true without spaces
        return '%' . json_encode($parameter) . ':true%';
    }

    /**
     * @param $idSite
     * @param $idContainerVersion
     * @param $idVariable
     * @return array|false
     * @throws \Exception
     */
    public function getContainerVariable($idSite, $idContainerVersion, $idVariable)
    {
        $table = $this->tablePrefixed;
        $bind = array(self::STATUS_ACTIVE, $idVariable, $idContainerVersion, $idSite);
        $variable = Db::fetchRow("SELECT * FROM $table WHERE status = ? and idvariable = ? and idcontainerversion = ? and idsite = ?", $bind);

        return $this->enrichVariable($variable);
    }

    /**
     * @param $idSite
     * @param $variableName
     * @return array|false
     * @throws \Exception
     */
    public function findVariableByName($idSite, $idContainerVersion, $variableName)
    {
        $table = $this->tablePrefixed;
        $bind = array(self::STATUS_ACTIVE, $idSite, $idContainerVersion, $variableName);
        $variable = Db::fetchRow("SELECT * FROM $table WHERE status = ? and idsite = ? and idcontainerversion = ? and `name` = ?", $bind);

        return $this->enrichVariable($variable);
    }

    /**
     * Whether one of the names is the same name as $name, compared as findVariableByName() compares them: with the
     * collation of the name column, which may for example ignore case and accents
     *
     * @param string[] $names
     * @throws Exception When the collation of the name column cannot be read
     */
    public function hasNameEqualTo(string $name, array $names): bool
    {
        $column = Db::fetchRow(
            "SELECT CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'name'",
            [$this->tablePrefixed]
        );
        $charset = (string) ($column['CHARACTER_SET_NAME'] ?? '');
        $collation = (string) ($column['COLLATION_NAME'] ?? '');
        if (!preg_match('/^\w+$/', $charset) || !preg_match('/^\w+$/', $collation)) {
            throw new Exception('The collation of the variable names cannot be read');
        }

        $value = "CONVERT(? USING $charset) COLLATE $collation";
        foreach (array_chunk(array_values($names), 500) as $chunk) {
            $list = implode(', ', array_fill(0, count($chunk), $value));
            if (Db::fetchOne("SELECT $value IN ($list)", array_merge([$name], $chunk))) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param int $idSite
     * @param string $deletedDate
     */
    public function deleteVariablesForSite($idSite, $deletedDate)
    {
        $table = $this->tablePrefixed;

        $query = "UPDATE $table SET status = ?, deleted_date = ? WHERE idsite = ? and status != ?";
        $bind = array(self::STATUS_DELETED, $deletedDate, $idSite, self::STATUS_DELETED);

        Db::query($query, $bind);
    }

    /**
     * @param int $idSite
     * @param int $idContainerVersion
     * @param int $idVariable
     * @param string $deletedDate
     */
    public function deleteContainerVariable($idSite, $idContainerVersion, $idVariable, $deletedDate)
    {
        $table = $this->tablePrefixed;

        $query = "UPDATE $table SET status = ?, deleted_date = ? WHERE idsite = ? and idcontainerversion = ? and idvariable = ? and status != ?";
        $bind = array(self::STATUS_DELETED, $deletedDate, $idSite, $idContainerVersion, $idVariable, self::STATUS_DELETED);

        Db::query($query, $bind);
    }

    /**
     * @param int $idSite
     * @param int $idContainerVersion
     * @param string $variableType The type of variable to filter by, such as 'MatomoConfiguration'
     * @return array
     */
    public function getContainerVariableIdsByType($idSite, $idContainerVersion, $variableType)
    {
        $bind = [self::STATUS_ACTIVE, $idSite, $idContainerVersion, $variableType];

        $table = $this->tablePrefixed;
        $variables = Db::fetchAll("SELECT idvariable FROM $table WHERE status = ? AND idsite = ? and idcontainerversion = ? and type = ? ORDER BY created_date ASC", $bind);

        return count($variables) ? array_column($variables, 'idvariable') : [];
    }

    protected function isNameAlreadyUsed(int $idSite, string $name, ?int $idContainerVersion = null): bool
    {
        return $this->isNameInUse($idSite, $idContainerVersion, $name);
    }

    private function enrichVariables($variables)
    {
        if (empty($variables)) {
            return array();
        }

        foreach ($variables as $index => $variable) {
            $variables[$index] = $this->enrichVariable($variable);
        }

        return $variables;
    }

    private function enrichVariable($variable)
    {
        if (empty($variable)) {
            return $variable;
        }

        $variable['idvariable'] = (int) $variable['idvariable'];
        $variable['idsite'] = (int) $variable['idsite'];
        $variable['idcontainerversion'] = (int) $variable['idcontainerversion'];

        if (!empty($variable['parameters'])) {
            $variable['parameters'] = json_decode($variable['parameters'], true);
        }
        if (empty($variable['parameters'])) {
            $variable['parameters'] = [];
        }

        if (!empty($variable['lookup_table'])) {
            $variable['lookup_table'] = json_decode($variable['lookup_table'], true);
        }
        if (empty($variable['lookup_table'])) {
            $variable['lookup_table'] = [];
        }

        return $variable;
    }
}
