<?php

/**
 * Ingestion allow-lists. Only connections and API hosts named here can be
 * driven by DatabaseConnector / ApiConnector. Anything else throws at
 * construction time so we never accidentally ETL from an unapproved source.
 */
return [
    'allowed_db_connections' => array_values(array_filter(
        explode(',', (string) env('INGEST_DB_ALLOW', 'sqlite,pgsql,mysql,legacy'))
    )),

    'allowed_api_hosts' => array_values(array_filter(
        explode(',', (string) env('INGEST_API_HOSTS', 'internal.example.com,analytics.internal'))
    )),
];
