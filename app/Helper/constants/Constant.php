<?php
/**
 * Asset and Application Constants
 *
 * This file defines constants used throughout the application for:
 * - Asset attributes
 * - User and partner details
 * - Business and contract data
 * - Technology categorization and charting
 * - Status and process tracking
 * - Date and time formatting
 * - URL formats
 * - Logging and file references
 * - Pagination and batch processing
 * - External connectors
 *
 * @category  Application
 * @package   App\Constants
 * @author    Sahil Saini
 * @copyright Copyright (c) 2025
 * @license   Proprietary
 * @version   1.0
 * @since     2025-05-23
 */

/**
 * Asset related constants
 */
const DISCOVERED_ASSET_DETAIL = 'Discovered asset detail';
const MAC_ADDRESS = 'Mac Address';
const HOST_NAME = 'Host Name';
const PRODUCT_NAME = 'Product Name';
const BRAND_NAME = 'Brand Name';
const TECHNOLOGY_TYPE = 'Technology Type';
const LOCATION_NAME = 'Location Name';
const GROUP_NAME = 'Group Name';
const ASSET_COUNT = 'Asset Count';
const TOTAL_QTY = 'Total qty';
const TOTAL_COST = 'Total Cost';
const ASSET_ID = 'Asset Id';
const PRODUCT_DESCRIPTION = 'Product Description';
const SERIAL_NUMBER = 'Serial Number';
const BRANDPRODUCTALAISID = 'bpm.BrandProductId as id';

/**
 * User related constants
 */
const USER = '<User>';

/**
 * Partner/Supplier related constants
 */
const PARTNER_TYPE = 'Partner Type';
const SUPPLIER_NAME = 'Supplier Name';
const SUPPORT_PARTNER = 'Support Partner';
const SUPPLIER = 'Supplier';
const COST_CENTER = 'Cost Center';

/**
 * Business/Contract related constants
 */
const BUSINESS_NAME = 'Business Name';
const CONTRACT_TYPE = 'Contract Type';
const RENEWAL_DATE = 'Renewal Date';
const DEFAULT_RENEWAL_YEARS = 'Default renewals years';

/**
 * Technology/Forecast/Chart related constants
 */
const TECH_TYPE = 'Tech Type';
const TECHNOLOGY_GROUPS = 'Technology Groups';
const TECH_FORECAST_CHART = 'techForecastChart:';
const TECH_GROUP_CHART = 'techGroupChart:';

/**
 * Status/Process related constants
 */
const COMPLETED = 'Completed';
const COMPLETED_STATUS = 'Completed';
const FAILED = 'Failed';
const NO_ACTION = 'no action';
const ALREADY_EXIST = "already_exist";
const DUPLICATE_ENTRY = 1062;

/**
 * Date/Time related constants
 */
const Y_M_D_H_I_S = 'Y-m-d H:i:s';
const FY_YTD = 'FY - YTD';
const UNKNOWN_DATE = 'Unknown Date';

/**
 * URL related constants
 */
const HTTP = 'http://';
const HTTP_WWW = 'http://www.'; // NOSONAR
const HTTPS_WWW = 'https://www.';
const HTTPS = 'https://';

/**
 * Log/File related constants
 */
const LARAVEL_LOG_FILE_PATH = 'logs/laravel.log';
const BULK_FILE_UPLOAD = 'bulk-file-upload';
const EXPORT_FILES_LOG_CHANNEL = 'export-files-job';

/**
 * Pagination/Batch related constants
 */
const DROPDOWN_PAGE_COUNT = 25;
const EXPORT_FILE_LIMIT = 5000;
const BATCH_SIZE = 1000;

/**
 * Connectors related constants
 */
const SIP_SOURCE = 'SIP';
const DEFAULT_PAGE_SIZE = 10;
const DEFAULT_LENGTH_FOR_ASSET_COMMENT = 512;
