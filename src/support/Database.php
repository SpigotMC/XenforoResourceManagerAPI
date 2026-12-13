<?php namespace XFRM\Support;
defined('_XFRM_API') or exit('No direct script access allowed here.');

use XFRM\Support\Config as Config;

class Database
{
    private $conn;

    public function __construct($username, $password, $hostname, $port, $database)
    {
        try {
            $this->conn = new \PDO(
                sprintf(
                    "mysql:host=%s;port=%s;dbname=%s",
                    $hostname,
                    $port,
                    $database
                ),
                $username,
                $password,
                [
                    \PDO::ATTR_PERSISTENT => true
                ]
            );

            $this->conn->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_WARNING);
        } catch (\Exception $ignored) {
            $this->conn = NULL;
        }
    }

    public static function initializeViaConfig()
    {
        return new Database(
            Config::$data['MYSQL_USERNAME'],
            Config::$data['MYSQL_PASSWORD'],
            Config::$data['MYSQL_HOSTNAME'],
            Config::$data['MYSQL_PORT'],
            Config::$data['MYSQL_DATABASE']
        );
    }

    public function listResources($category, $page, $limit, $order = null, $direction = null)
    {
        $offset = $limit * ($page - 1);

        if (!is_null($this->conn)) {
            $categoryClause = is_null($category) ? '' : 'AND r.resource_category_id = :resource_category_id';
            $resStmt = $this->_resource($categoryClause, $limit, $offset, $order, $direction);

            if (!empty($categoryClause)) {
                $resStmt->bindParam(':resource_category_id', $category);
            }

            if ($resStmt->execute()) {
                $resources = $resStmt->fetchAll();

                for ($i = 0; $i < count($resources); $i++) {
                    $resource = $resources[$i];
                    $resource['fields'] = $this->_resource_fields($resource['resource_id']);
                    $resources[$i] = $resource;
                }

                return $resources;
            }
        }

        return NULL;
    }

    public function getResource($resource_id)
    {
        if (!is_null($this->conn)) {
            $resourceClause = 'AND r.resource_id = :resource_id';
            $resStmt = $this->_resource($resourceClause);
            $resStmt->bindParam(':resource_id', $resource_id);

            if ($resStmt->execute()) {
                $resource = $resStmt->fetch();
                if (!is_null($resource) && $resource !== false) {
                    $resource['fields'] = $this->_resource_fields($resource['resource_id']);
                    return $resource;
                }
            }
        }

        return NULL;
    }

    public function getResourcesByUser($user_id, $page, $limit)
    {
        $offset = $limit * ($page - 1);

        if (!is_null($this->conn)) {
            $userClause = 'AND r.user_id = :user_id';
            $resStmt = $this->_resource($userClause, $limit, $offset);
            $resStmt->bindParam(':user_id', $user_id);

            if ($resStmt->execute()) {
                $resources = $resStmt->fetchAll();

                for ($i = 0; $i < count($resources); $i++) {
                    $resource = $resources[$i];
                    $resource['fields'] = $this->_resource_fields($resource['resource_id']);
                    $resources[$i] = $resource;
                }

                return $resources;
            }
        }

        return NULL;
    }

    public function listResourceCategories()
    {
        if (!is_null($this->conn)) {
            $catStmt = $this->conn->prepare("SELECT resource_category_id, category_title, category_description FROM xf_resource_category");

            if ($catStmt->execute()) {
                return $catStmt->fetchAll();
            }
        }

        return NULL;
    }

    public function getResourceUpdate($update_id)
    {
        if (!is_null($this->conn)) {
            $updateStmt = $this->_resource_update('AND r.resource_update_id = :resource_update_id');
            $updateStmt->bindParam(':resource_update_id', $update_id);

            if ($updateStmt->execute()) {
                return $updateStmt->fetch();
            }
        }

        return NULL;
    }

    public function getResourceUpdates($resource_id, $page, $limit, $order = null, $direction = null)
    {
        $offset = $limit * ($page - 1);

        if (!is_null($this->conn)) {
            // Filter by rv instead of r: PDO sends the id as a string, and then MySQL does not apply a filter on r to rv.
            // It would read all versions of the resource again for each of its updates.
            $updatesStmt = $this->_resource_update('AND rv.resource_id = :resource_id', $limit, $offset, $order, $direction);
            $updatesStmt->bindParam(':resource_id', $resource_id);

            if ($updatesStmt->execute()) {
                return $updatesStmt->fetchAll();
            }
        }

        return NULL;
    }

    public function getResourceVersion($version_id)
    {
        if (!is_null($this->conn)) {
            $versionStmt = $this->_resource_version('AND rv.resource_version_id = :resource_version_id');
            $versionStmt->bindParam(':resource_version_id', $version_id);

            if ($versionStmt->execute()) {
                return $versionStmt->fetch();
            }
        }

        return NULL;
    }

    public function getResourceVersions($resource_id, $page, $limit, $order = null, $direction = null)
    {
        $offset = $limit * ($page - 1);

        if (!is_null($this->conn)) {
            $versionsStmt = $this->_resource_version('AND rv.resource_id = :resource_id', $limit, $offset, $order, $direction);
            $versionsStmt->bindParam(':resource_id', $resource_id);

            if ($versionsStmt->execute()) {
                return $versionsStmt->fetchAll();
            }
        }

        return NULL;
    }

    public function getUser($user_id)
    {
        if (!is_null($this->conn)) {
            $userStmt = $this->conn->prepare(
                "SELECT u.user_id, u.username, u.resource_count, u.avatar_date, u.gravatar, u.last_activity, u.visible, up.allow_view_profile, up.allow_view_identities
                FROM xf_user u
                    INNER JOIN xf_user_privacy up
                        ON up.user_id = u.user_id
                WHERE u.user_id = :user_id
                GROUP BY u.user_id"
            );

            $userStmt->bindParam(':user_id', $user_id);

            $identStmt = $this->conn->prepare(
                "SELECT ufv.field_id, ufv.field_value
                FROM xf_user_field_value ufv
                    INNER JOIN xf_user u
                        ON u.user_id = ufv.user_id
                    INNER JOIN xf_user_field uf
                        ON uf.field_id = ufv.field_id AND uf.display_group = 'contact'
                WHERE ufv.user_id = :user_id AND ufv.field_value IS NOT NULL AND ufv.field_value != ''"
            );

            $identStmt->bindParam(':user_id', $user_id);

            if ($userStmt->execute() && $identStmt->execute()) {
                $fetched = $userStmt->fetch();
                if (!is_null($fetched) && $fetched !== false) {
                    $out = new \stdClass();
                    $out->user = $fetched;
                    $out->ident = $identStmt->fetchAll();
                    return $out;
                }
            }
        }

        return NULL;
    }

    public function findUser($username)
    {
        if (!is_null($this->conn)) {
            $userIdStmt = $this->conn->prepare("SELECT user_id FROM xf_user WHERE username = :username LIMIT 1");
            $userIdStmt->bindParam(':username', $username);

            if ($userIdStmt->execute()) {
                $fetched = $userIdStmt->fetch();
                if (!is_null($fetched) && $fetched !== false) {
                    return $this->getUser($fetched['user_id']);
                }
            }
        }

        return NULL;
    }

    private function _resource($additional_where_clauses, $limit = 1, $offset = null, $order = null, $direction = null)
    {
        $orderOptions = [
            'id' => 'r.resource_id',
            'first_release' => 'r.resource_date',
            'last_update' => 'r.last_update',
            'download_count' => 'r.download_count',
        ];
        $orderClause = $this->prepare_order_options($orderOptions, $order, $direction);
        $offsetClause = is_null($offset) ? '' : 'OFFSET :offset';

        // The subquery finds the resources of this page first. Otherwise, all rows skipped by OFFSET are joined as well.
        $query = sprintf(
            "SELECT r.resource_id, r.title, r.tag_line, r.user_id, r.username, r.price, r.currency, r.download_count, r.update_count, r.rating_count, r.review_count, r.rating_avg, r.icon_date, r.resource_date, r.last_update, rv.version_string, rv.download_url, ru.message, rc.resource_category_id, rc.category_title, rc.category_description
            FROM (
                    SELECT r.resource_id
                    FROM xf_resource r
                    WHERE r.resource_state = 'visible'
                          %s
                    %s
                    LIMIT :limit
                    %s
                ) page
                INNER JOIN xf_resource r
                    ON page.resource_id = r.resource_id
                INNER JOIN xf_resource_version rv 
                    ON r.current_version_id = rv.resource_version_id 
                INNER JOIN xf_resource_update ru
                    ON r.description_update_id = ru.resource_update_id
                INNER JOIN xf_resource_category rc
                    ON r.resource_category_id = rc.resource_category_id
            %s",
            $additional_where_clauses,
            $orderClause,
            $offsetClause,
            $orderClause
        );

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':limit', $limit, \PDO::PARAM_INT);

        if (!is_null($offset)) {
            $stmt->bindParam(':offset', $offset, \PDO::PARAM_INT);
        }

        return $stmt;
    }

    private function _resource_fields($resource_id)
    {
        if (!is_null($this->conn)) {
            $fieldsStmt = $this->conn->prepare(
                "SELECT rfv.field_id, rfv.field_value as actual_field_value, rf.field_choices as possible_field_values
                FROM xf_resource_field_value rfv
                    INNER JOIN xf_resource_field rf
                        ON rf.field_id = rfv.field_id
                WHERE rfv.resource_id = :resource_id"
            );

            $fieldsStmt->bindParam(':resource_id', $resource_id);

            if ($fieldsStmt->execute()) {
                $fields = $fieldsStmt->fetchAll();
                if (!is_null($fields) && $fields !== false) {
                    return $fields;
                }
            }
        }

        return NULL;
    }

    private function _resource_update($additional_where_clauses, $limit = 1, $offset = null, $order = null, $direction = null)
    {
        $orderOptions = [
            'id' => 'r.resource_update_id',
            'post_date' => 'r.post_date',
            'download_count' => 'rv.download_count',
        ];
        $orderClause = $this->prepare_order_options($orderOptions, $order, $direction);
        $offsetClause = is_null($offset) ? '' : 'OFFSET :offset';

        // There is no index on rv.resource_update_id, but one that starts with rv.resource_id.
        // Without the condition on resource_id, every request reads the whole xf_resource_version table.
        $query = sprintf(
            "SELECT r.resource_update_id, r.resource_id, r.post_date, r.title, r.message,
                   rv.resource_version_id, rv.version_string, rv.download_count
            FROM xf_resource_update r
                INNER JOIN xf_resource_version rv
                    ON r.resource_id = rv.resource_id AND r.resource_update_id = rv.resource_update_id
                INNER JOIN xf_resource res ON r.resource_id = res.resource_id
            WHERE r.message_state = 'visible'
                AND rv.version_state = 'visible'
                AND res.resource_state = 'visible'
                %s
            %s
            LIMIT :limit
            %s",
            $additional_where_clauses,
            $orderClause,
            $offsetClause
        );

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':limit', $limit, \PDO::PARAM_INT);

        if (!is_null($offset)) {
            $stmt->bindParam(':offset', $offset, \PDO::PARAM_INT);
        }

        return $stmt;
    }

    private function _resource_version($additional_where_clauses, $limit = 1, $offset = null, $order = null, $direction = null)
    {
        $orderOptions = [
            'id' => 'rv.resource_version_id',
            'release_date' => 'rv.release_date',
            'download_count' => 'rv.download_count',
        ];
        $orderClause = $this->prepare_order_options($orderOptions, $order, $direction);
        $offsetClause = is_null($offset) ? '' : 'OFFSET :offset';

        $query = sprintf(
            "SELECT rv.resource_version_id, rv.resource_id, ru.resource_update_id, rv.version_string, rv.release_date, rv.download_url, rv.download_count
            FROM xf_resource_version rv
                INNER JOIN xf_resource r 
                    ON r.resource_id = rv.resource_id
                LEFT JOIN xf_resource_update ru 
                    ON ru.resource_update_id = rv.resource_update_id AND ru.message_state = 'visible'
            WHERE rv.version_state = 'visible' AND r.resource_state = 'visible'
                %s
            %s
            LIMIT :limit
            %s",
            $additional_where_clauses,
            $orderClause,
            $offsetClause
        );

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':limit', $limit, \PDO::PARAM_INT);

        if (!is_null($offset)) {
            $stmt->bindParam(':offset', $offset, \PDO::PARAM_INT);
        }

        return $stmt;
    }

    private function prepare_order_options($order_options, $order, $direction)
    {
        if (!empty($order) && array_key_exists($order, $order_options)) {
            $column = $order_options[$order];
        } else {
            $column = array_shift($order_options);
        }

        $dir = strtolower($direction) === 'desc' ? 'DESC' : 'ASC';

        return sprintf(' ORDER BY %s %s ', $column, $dir);
    }
}
