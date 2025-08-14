<?php

namespace App\Services\Traits\v8;

use Illuminate\Support\Facades\DB;

/**
 * Trait ProjectConstantTrait
 *
 * This trait provides a centralized way to manage database connection names,
 * database names, and other project-specific constants. It helps maintain consistency
 * and avoids hardcoding values across the application.
 */
trait ProjectConstantTrait
{
    /**
     * The name of the core application database.
     * This value is retrieved dynamically from the configuration.
     *
     * @var string|null
     */
    protected $coreDatabaseName;

    /**
     * The name of the SIP (System Integration Platform) database.
     * This value is retrieved dynamically from the configuration.
     *
     * @var string|null
     */
    protected $sipDatabaseName;

    /**
     * The name of the OCS (Operations Control System) database.
     *
     * @var string|null
     */
    protected $ocsDbName;

    /**
     * The name of the OCS internal database.
     *
     * @var string|null
     */
    protected $ocsInternalDbName;

    /**
     * The name of the API database.
     *
     * @var string|null
     */
    protected $apiDbName;

    /**
     * The database connection name for the SIP database.
     * This should match the connection key defined in `config/database.php`.
     *
     * @var string
     */
    protected $sipConnection = 'mysql_sip';

    /**
     * The database connection name for the core application database.
     * This should match the connection key defined in `config/database.php`.
     *
     * @var string
     */
    protected $coreConnection = 'mysql';

    /**
     * The database connection name for the Data Warehouse (DWH) database.
     * This should match the connection key defined in `config/database.php`.
     *
     * @var string
     */
    protected $dwhConnection = 'mysql_dwh';

    /**
     * A constant message for null implementation cases.
     * Used as a placeholder when an implementation is missing.
     */
    protected const NULL_IMPLEMENTATION = "null implementation";

    /**
     * A flag to indicate whether the database configurations have been initialized.
     * This ensures that values are set only once to prevent redundant operations.
     *
     * @var bool
     */
    protected $initialized = false;

    /**
     * A variable to store the smart user role ID.
     * This can be used for role-based access control in the application.
     *
     * @var mixed
     */
    protected $smartUserRoleId;

    /**
     * A variable to store the secret key for API authentication.
     * This is typically used for signing requests or encrypting sensitive data.
     *
     * @var string|null
     */
    private $secretKey;


    /**
     * A variable to store the base URL for the API.
     * This is used to construct full URLs for API endpoints.
     *
     * @var string|null
     */
    private $apiBaseURL;

    /**
     * Initializes the database configuration by retrieving values from `config/database.php`.
     *
     * This method ensures that database names are loaded dynamically and prevents
     * multiple initializations by using a flag.
     *
     * @return void
     */
    public function initializeConstants()
    {
        if (!$this->initialized) {
            $connection = DB::connection()->getDriverName();

            // Retrieve the core database name from configuration
            $this->coreDatabaseName = config('database.connections.mysql.database');

            // Retrieve the SIP database name from configuration
            $this->sipDatabaseName = config('database.connections.mysql_sip.database');

            // Retrieve the OCS database name from configuration
            $this->ocsDbName = ($connection === 'sqlite') ? '' : config('database.connections.mysql_ocs.database') . '.';

            // Retrieve the OCS internal database name from configuration
            $this->ocsInternalDbName = config('database.connections.mysql_internal_ocs.database');

            // Retrieve the API database name from configuration
            $this->apiDbName = config('database.connections.mysql.database');

            // Mark the configuration as initialized
            $this->initialized = true;
        }
    }
    
    /**
     * Retrieves the Secret Key
     *
     * @return string
     */
    public function getSecretKey(): ?string
    {
        if (empty($this->secretKey)) {
            $this->secretKey = config('app.secret_key');
        }
        return $this->secretKey ?? null;
    }

    /**
     * Retrieves the base URL for the API.
     *
     * @return string
     */
    public function getApiBaseUrl(): ?string
    {
        if (empty($this->apiBaseURL)) {
            $this->apiBaseURL = config('app.app_base_url');
        }
        return $this->apiBaseURL ?? null;
    }
}
