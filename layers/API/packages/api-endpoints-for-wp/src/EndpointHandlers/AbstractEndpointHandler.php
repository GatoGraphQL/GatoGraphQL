<?php

declare(strict_types=1);

namespace PoPAPI\APIEndpointsForWP\EndpointHandlers;

use PoP\Root\App;
use PoPAPI\APIEndpoints\AbstractEndpointHandler as UpstreamAbstractEndpointHandler;

use function add_action;
use function add_filter;
use function constant;
use function add_rewrite_endpoint;
use function trim;

abstract class AbstractEndpointHandler extends UpstreamAbstractEndpointHandler
{
    /**
     * Initialize the client
     */
    public function initialize(): void
    {
        parent::initialize();

        /**
         * The service is initialized once per AppThread, but WordPress hooks are global
         * to the request
         */
        if (!App::isMainAppThread()) {
            return;
        }

        /**
         * Subject to the endpoint having been defined
         */
        if (!$this->endpoint) {
            return;
        }
        /**
         * Register the endpoints
         */
        add_action(
            'init',
            $this->addRewriteEndpoints(...)
        );
        add_filter(
            'query_vars',
            $this->addQueryVar(...),
            10,
            1
        );
        add_action(
            'parse_request',
            $this->parseRequest(...)
        );

        // // If it is a partial endpoint, we must add all the combinations of routes to Cortex
        // if (!$this->doesEndpointMatchWholeURL()) {
        //     App::addFilter(
        //         'route-endpoints',
        //         $this->getRouteEndpoints(...),
        //         10,
        //         1
        //     );
        // }
    }

    // public function getRouteEndpoints(array $endpoints): array
    // {
    //     return array_merge(
    //         $endpoints,
    //         [
    //             $this->endpoint
    //         ]
    //     );
    // }
    /**
     * If the endpoint for the client is requested, do something
     */
    public function parseRequest(): void
    {
        if (!$this->isEndpointRequested()) {
            return;
        }
        $this->executeEndpoint();
    }

    /**
     * Execute the endpoint. Function to override
     */
    protected function executeEndpoint(): void
    {
        // Do nothing here, override
    }

    /**
     * The mask indicates where to apply the endpoint rewriting
     * @see https://codex.wordpress.org/Rewrite_API/add_rewrite_endpoint
     *
     * Using EP_ROOT means that whole URL must match the endpoint.
     */
    protected function getRewriteMask(): int
    {
        return $this->doesEndpointMatchWholeURL() ? constant('EP_ROOT') : constant('EP_ALL');
    }

    /**
     * Add the endpoints to WordPress
     */
    public function addRewriteEndpoints(): void
    {
        /** @var string */
        $endpoint = $this->endpoint;
        // The endpoint passed to `add_rewrite_endpoint` cannot have "/" on either end, or it doesn't work
        add_rewrite_endpoint(trim($endpoint, '/'), $this->getRewriteMask());
    }

    /**
     * Add the endpoint query vars
     * @return mixed[]
     * @param string[] $query_vars
     */
    public function addQueryVar(array $query_vars): array
    {
        /** @var string */
        $endpoint = $this->endpoint;
        $query_vars[] = $endpoint;
        return $query_vars;
    }
}
