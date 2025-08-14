<?php

namespace app\Helper;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;
use App\Jobs\v8\AADAlert;
use App\Models\LocationType;
use App\Models\User\UserRole;
use Illuminate\Support\Facades\DB;
use App\Models\User\User;
use App\Exceptions\CustomException;

/** php:S112 is Used to ignore the throw Generic exception sonar error
 * @SuppressWarnings("php:S112")
 */
class CommonHelper {

    // This function is used to save logs with specific pattern
    public function insertCommonLogs($exception) {
        try {
            $request = request();
            $isReq = $request instanceof \Illuminate\Http\Request;
            $user = isset(auth('api')->user()->UserId) ? auth('api')->user()->UserId : null;
            $functionName = debug_backtrace()[2]['function'] ?? null;

            $className = debug_backtrace()[2]['class'] ?? null;
            $ip=$isReq ? $request->ip() : null;
            $jsonData = $this->setLogData($exception,null,"$functionName::$className",$user,$ip);


            $separator = "\n" . str_repeat("=", 80) . "\n";
            $logDataFormatted = $separator . json_encode($jsonData, JSON_PRETTY_PRINT);
            Log::channel('app_logs')->error($logDataFormatted);
            return $jsonData;
        } catch (Exception $e) {
            Log::error("CommonHelper File Error:-" . $e);
            throw new Exception($e->getMessage());
        }
    }

    public function setLogData($exception = null,$emailDetails = null, $eventSource = null, $user=null,$ip=null,$payload=null,$endPoint=null) {
        return [
            'timestamp' => Carbon::now('UTC') . ' UTC',
            'eventSource' => $eventSource,
            'severity' =>$exception? $exception->getCode(): 'INFO',
            'request' => [
                'endpoint' => $endPoint,
                'payload' => $payload
            ],
            'technicalDetails' => [
                'errorMessage' =>$exception? $exception->getMessage(): null,
                'errorLine' => $exception? $exception->getLine(): null,
                'errorFile' => $exception?$exception->getFile() : null,
                'context' => [
                    'type' => $emailDetails?$emailDetails['emailType']:null,
                    'recipients' =>$emailDetails?$emailDetails['recipients']:null,
                    'status' =>  $emailDetails?$emailDetails['status']:null
                ]
            ],
            'stackTrace' => $exception? ($exception->getTrace() ? array_slice($exception->getTrace(), 0, 5) : null):null,
            'userInfo' => [
                'userID' => $user,
                'ipAddress' => $ip
            ]
        ];
    }
    public  function logEmailSent($emailType, $recipients=null, $status = 'initiated', $exception = null)
    {
        try {
            $request = request();
            $isReq = $request instanceof \Illuminate\Http\Request;
            $user = isset(auth('api')->user()->UserId) ? auth('api')->user()->UserId : null;
            $ip=$isReq ? $request->ip() : null;
            $emailData['emailType'] = $emailType;
            $emailData['recipients'] = $recipients;
            $emailData['status'] = $status;
            $logData= $this->setLogData(null,$emailData,null,$user,$ip);
            $separator = "\n" . str_repeat("=", 80) . "\n";
            $logDataFormatted = $separator . json_encode($logData, JSON_PRETTY_PRINT);

            if ($exception) {
                Log::channel('failed-email-logs')->error($logDataFormatted);
            } else {
                Log::channel('sent-email-logs')->info($logDataFormatted);
            }
        } catch (\Exception $e) {
            Log::error("CommonHelper Email Logging Error: " . $e->getMessage());
        }
    }

    /**
     * This function extracts and returns specific details from an exception message.
     */
    public function getExceptionMessage($e) {
        $exceptionValue = explode('****', $e->getMessage());
        return [
            'message' => $exceptionValue[0] ?? '',
            'eventSource' => $exceptionValue[1] ?? ''
        ];
    }

    /**
     * This function is used to create a alerts for
     * created and matched assets from OCS
     */
    public function createAlertsForOCS(...$req) {
        try {
            $brandProductId = $req[0];
            $assignedUserId = $req[1];
            $assignedClientId = $req[2];
            $type = $req[3];
            $itemTechId = $req[4];
            $userId = $req[5];
            $clientId = $req[6];

            AADAlert::dispatch(
                $brandProductId,
                $assignedClientId,
                $assignedUserId,
                $type,
                $itemTechId,
                $userId,
                $clientId
            )->delay(now()->addSeconds(5));
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
    /**
     * function to log the data
     */
    public function logData(string $channel, string $message, $data): void {
        Log::channel($channel)->debug($message, [
            'Object' => $data,
            'Timestamp' => now('UTC'),
        ]);
    }
    /**
     * This function is used to filter the specific dynamic attirute from the array of
     * attributes and remove the specific attribute from the original array as it using
     * by reference parameter
     * use TechAttributes model for attribute names that model have the const defined
     * for attribute name
     */
    public function filterTechAttribiute(array $array, string $attributeName): array {
        try {
            $filteredAttribute = [];
            $array = array_filter($array, function ($item) use (&$filteredAttribute, $attributeName) {
                if ($item['AttributeName'] === $attributeName) {
                    $filteredAttribute = $item;
                    return false;
                }
                return true;
            });

            return $filteredAttribute;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * The function is used to get the per page value from the request
     * if perPage is not present in the request then it will return the default value
     */
    public function getPerPage($req) {
        try {
            // Default per-page count
            $defaultPerPage = DEFAULT_PAGE_SIZE;

            // FIXME: Request object is a concern of controller or middleware, not helper. It should not be here because it makes the helper tightly coupled with the request structure.
            // Extract per-page value based on request type
            if ($req instanceof \Illuminate\Http\Request) {
                $inputs = $req->isMethod('get') ? $req->query() : $req->all();
                $res = $this->extractPerPageFromArray($inputs) ?? $defaultPerPage;
            } elseif ($req instanceof \Illuminate\Support\Collection) {
                $res = $this->extractPerPageFromArray($req->toArray()) ?? $defaultPerPage;
            } elseif (is_array($req)) {
                $res = $this->extractPerPageFromArray($req) ?? $defaultPerPage;
            } elseif (is_object($req)) {
                $res = $this->extractPerPageFromObject($req) ?? $defaultPerPage;
            } else {
                $res = $defaultPerPage;
            }

            return (int) $res ?? throw new CustomException('Per Page value not found');
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * This all functions are related to the getPerPage function
     *! [
        extractPerPageFromObject,
        extractPerPageFromArray,
        isPerPageKey
        ]
     */
    private function extractPerPageFromObject($object) {
        // Check if object has a property '0' containing an array
        if (property_exists($object, '0') && is_array($object->{'0'})) {
            return $this->extractPerPageFromArray($object->{'0'});
        }

        // Iterate over object properties
        foreach (get_object_vars($object) as $key => $value) {
            if ($this->isPerPageKey($key) && $value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function extractPerPageFromArray(array $array) {
        foreach ($array as $key => $value) {
            if ($this->isPerPageKey($key) && $value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function isPerPageKey($key) {
        return strcasecmp($key, 'PerPage') === 0;
    }


    public function renewalCondition($key = '' , $operator = '', $condition = '') : string
    {
        return `$key $operator $condition`;
    }

    public function m365Lastdates(int $startDays, ?int $endDays = null): string
    {
        try {
            // Define the base activity logic
            $activityLogic = 'GREATEST(
                COALESCE(s1.LastLogin, "2000-01-01"),
                COALESCE(s1.ExchangeLastActivityDate, "2000-01-01"),
                COALESCE(s1.OneDriveLastActivityDate, "2000-01-01"),
                COALESCE(s1.SharePointLastActivityDate, "2000-01-01"),
                COALESCE(s1.TeamsLastActivityDate, "2000-01-01"),
                COALESCE(s1.YammerLastActivityDate, "2000-01-01"),
                COALESCE(s1.SkypeForBusinessLastActivityDate, "2000-01-01")
            )';
            $condition = "$activityLogic";
            if ($endDays !== null) {
                $condition .= " BETWEEN (CAST(NOW() AS DATE) + INTERVAL $startDays DAY) AND (CAST(NOW() AS DATE) + INTERVAL $endDays DAY)";
            } else {
                // THIS IS FOR old_90days
                $condition .= " <= (CAST(NOW() AS DATE) + INTERVAL $startDays DAY)";
            }
            return "SUM(IF(($condition) AND (s1.UserPrincipalName_SipUser IS NOT NULL), 1, 0))";
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function getS3ObjectUrl($s3, $path) {
        return $s3->temporaryUrl(
            $path,
            now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
        );
    }

    public function getFileContentFromS3Url($url) {
        return file_get_contents($url);
    }

    public static function formatDateToISO8601($date) {
        return !empty($date) ? \Carbon\Carbon::parse($date)->toIso8601String() : null;
    }

    public static function isDateWithinRange($date, $startDate, $endDate)
    {
        return $date->between(
            Carbon::createFromFormat('Y-m-d', $startDate),
            Carbon::createFromFormat('Y-m-d', $endDate)
        );
    }

    public function existInCollection($data) {
        return !empty($data);
    }

    public function getSmartUser($column = null)
    {
        try {
            // Start building the query
            $query = DB::table('UserRole')
            ->where([
                ['UserRoleName', '=', UserRole::SMARTCREATOR],
                ['UserRoleStatus', '=', ACTIVE],
            ]);

            if ($column !== null) {
                return $query->value($column);
            } else {
                return $query->get();
            }
        } catch (\Exception $e) {
            throw new \Exception("Error retrieving smart user: " . $e->getMessage());
        }
    }

    public static function dateFormat($date, $format) {
        return Carbon::createFromFormat(DATE_FORMAT_DATABASE, $date)->format($format);
    }

    /**
     * This function is used to subtract the sum of an array from the first element
     * of the array and return the maximum value between 0 and the result.
     * It sorts the array in descending order before performing the subtraction.
     * @param array $values The array of values to be processed.
     * @return int The maximum value between 0 and the result of the subtraction.
     * @throws Exception If the input is not an array or if the array is empty.
     */
    public function subtractDescending(array $values): int
    {
        try {
            rsort($values);
            $base = array_shift($values);
            $result = $base - array_sum($values);
            return max(0, $result);
        } catch (\Exception $e) {
            throw new \Exception("Error subtract Descending: " . $e->getMessage());
        }
    }

    public function getDatasource(array $sourceNames, ?string $column = null): array
    {
        try {
            $query = DB::table('DataSource')
                ->whereIn('SourceName', $sourceNames)
                ->where('Status', ACTIVE);

            return $column
                ? $query->pluck($column)->toArray()
                : $query->pluck('DataSourceId', 'SourceName')->toArray();
        } catch (\Exception $e) {
            throw new \Exception("Error subtract Descending: " . $e->getMessage());
        }
    }

    public function bulkUploadStaticColumns() {
        return [
            'Brand',
            'Product',
            'Location Name',
            'Department Name',
            'Assign To',
            'Asset Id',
            'Status',
            'Order Number',
            'Purchase Date',
            'Warranty End Date',
            'Comment',
            'Cost Type',
            'Payment Partner',
            'Payment Type',
            'Payment Period',
            'First Payment Date',
            'Last Payment Date',
            'Renewal Date',
            'Budget Currency',
            'Budget Payment Value',
            'Actual Currency',
            'Actual Payment Value',
            'Cost Center',
            'Supplier',
            'Support Partner'
        ];
    }

    /**
     * Extracts the filename from an S3 file key.
     *
     * @param string $fileKey The S3 object key (e.g., path/to/filename.ext)
     * @return string The filename (e.g., filename.ext)
     */
    public function getFileNameFromS3Key(string $fileKey): string
    {
        return basename($fileKey);
    }
    
    /**
     * Converts a CPU speed value into MHz.
     *
     * Accepts raw integers (Hz), strings with units (e.g., "2.5 GHz", "2500 MHz", "2500000000 Hz"),
     * and intelligently determines the unit.
     *
     * @param int|float|string $input
     * @return string Formatted string in MHz (e.g., "2500 MHz")
     */
    public function normalizeFrequencyToMHz(int|float|string $input): string
    {
        $inputString = strtolower(trim((string) $input));

        // Extract the numeric portion (float) from the input
        if (!preg_match('/([\d.]+)/', $inputString, $matches)) {
            return '0 MHz'; // fallback for invalid input
        }

        $value = (float) $matches[1];

        // Determine the unit type and calculate MHz accordingly
        return match (true) {
            str_contains($inputString, 'ghz') => round($value * 1000, 2) . ' MHz',
            str_contains($inputString, 'mhz') => round($value, 2) . ' MHz',
            str_contains($inputString, 'hz')  => round($value / 1_000_000, 2) . ' MHz',
            default => $value > 10_000_000 // assume raw Hz if too large
                ? round($value / 1_000_000, 2) . ' MHz'
                : round($value, 2) . ' MHz', // assume already in MHz
        };
    }
}
