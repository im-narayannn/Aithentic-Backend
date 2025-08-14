<?php
/**
 * Copyright (c) 2025 Aithentic, Inc.
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

declare(strict_types=1);

namespace App\Services\Traits\v8;

use Illuminate\Support\Facades\DB;
use App\Models\User\UserRole;
use App\Exceptions\CustomException;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trait SystemUserTrait
 *
 * Provides utility methods to retrieve user-related data from the database
 * such as specific system users and roles.
 */
trait SystemUserTrait
{
    /**
     * Email of the Smart Asset Creator system user.
     */
    private const SMART_ASSET_CREATOR_EMAIL = "smartassetcreation@aithentic.com";
    /**
     * Email of the Smart Product Creator system user.
     */
    private const SMART_PRODUCT_CREATOR_EMAIL = "smartproductcreation@aithentic.com";
    /**
     * Email of the Scheduler system user.
     */
    private const SCHEDULER_EMAIL = 'scheduler@aithentic.com';
    /**
     * Retrieve the UserId of the Smart Asset Creator user.
     *
     * @return int|null
     *
     * @throws CustomException If a database error occurs.
     */
    protected function getSmartAssetCreatorUserId(): ?int
    {
        try {
            return DB::table('User')
                ->where("Email", self::SMART_ASSET_CREATOR_EMAIL)
                ->value('UserId') ?? null;
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }
    /**
     * Retrieve the UserId of the Smart Product Creator user.
     *
     * @return int|null
     *
     * @throws CustomException If a database error occurs.
     */
    protected function getSmartProductCreatorUserId(): ?int
    {
        try {
            return DB::table('User')
                ->where("Email", self::SMART_PRODUCT_CREATOR_EMAIL)
                ->value('UserId') ?? null;
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }
    /**
     * Retrieve the UserRoleId for the SMARTCREATOR role.
     *
     * @return int|null
     *
     * @throws CustomException If a database error occurs.
     */
    protected function getSmartCreatorUserRoleId(): ?int
    {
        try {
            return DB::table('UserRole')
                ->where([
                    ['UserRoleName', '=', UserRole::SMARTCREATOR],
                    ['UserRoleStatus', '=', ACTIVE],
                ])
                ->value('UserRoleId') ?? null;
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }
    /**
     * Retrieve scheduler user data.
     *
     * If a column is provided, only that column's value will be returned.
     * Otherwise, returns the full user record as a collection.
     *
     * @param string|null $column Column name to fetch, or null for full user record.
     * @return mixed
     *
     * @throws CustomException If a database error occurs.
     */
    protected function getSchedularUser($column = null)
    {
        try {
            $query = DB::connection('mysql')
                ->table('User')
                ->where('Email', self::SCHEDULER_EMAIL);
            return $column !== null ? $query->value($column) : $query->get();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }
}
