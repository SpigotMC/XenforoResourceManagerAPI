<?php namespace XFRM\Controller;
defined('_XFRM_API') or exit('No direct script access allowed here.');

use XFRM\Object\Resource as Resource;
use XFRM\Util\RequestUtil as Req;

class ResourceController
{
    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    public function listResources()
    {
        $out = [];

        $resources = $this->database->listResources(Req::category(), Req::page(), Req::limit(), Req::order(), Req::direction());

        if (is_null($resources)) {
            return NULL;
        }

        foreach ($resources as $resource) {
            $out[] = new Resource($resource);
        }

        return $out;
    }

    public function getResource()
    {
        if (Req::checkIdParam()) {
            $resource = $this->database->getResource(Req::id());

            if (!is_null($resource) && $resource !== false) {
                return new Resource($resource);
            }
        }

        return NULL;
    }

    public function getResourcesByAuthor()
    {
        $out = [];

        if (Req::checkIdParam()) {
            $resources = $this->database->getResourcesByUser(Req::id(), Req::page(), Req::limit());

            if (is_null($resources)) {
                return NULL;
            }

            foreach ($resources as $resource) {
                $out[] = new Resource($resource);
            }
        }

        return $out;
    }
}
