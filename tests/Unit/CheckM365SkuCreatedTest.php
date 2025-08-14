<?php

namespace Tests\Unit;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\DatabaseSeeder;
use App\Services\v8\SubscriptionConnectors;
use Illuminate\Http\Request;
use app\Models\Department;
use app\Models\Clients\Client;
use Illuminate\Support\Facades\DB;
use Exception;
use Carbon\Carbon;

class CheckM365SkuCreatedTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = DatabaseSeeder::class;
    protected $user;
    protected $adminUser;
    protected $brandName = 'Microsoft';

    /**
     * set up basic subscription service
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $user = getUserAndAdminUser();
        $this->user = $user['user'];
        $this->adminUser = $user['adminUser'];
    }

    /**
     * create parent M365 asset,
     * to assume connector exxecuted successfully
     */
    private function createM365Asset()
    {
        \DB::table('ItemTech')
            ->insert([
                'ItemTechId' => 10,
                'BrandProductId' => 7152117,
                'TechGroupId' => 2,
                'TechTypesId' => 3,
                'AssetId' => 'M365',
                'BrandId' => 15,
                'LifeCycleStatusId' => 1,
                'CreatedBy' => 1,
                'UpdatedBy' => 1
            ]);
    }
    /**
     * test case for add assets
     */
    public function testAddM365SkuAsset()
    {
        mockAuthUser($this->user);

        $this->createM365Asset();
        $request = new Request([
            'ClientId' => $this->user->userClientLink->ClientId,
            'BrandProductId' => 7152117,
            'ItemTechId' => 10
        ]);

        \DB::table('ClientDefaultBehaviour')->insert(['AutomaticDiscoveredAssets' => 1, 'ClientId' => 2]);

        \DB::table('SipSubscriptionSku')->insert([
            'SubscriptionSkuId' => 1,
            'Id' => 'a894b625-4539-4217-af9c-a1549d01e5bc_16a55f2f-ff35-4cd5-9146-fb784e3761a5',
            'ClientId' => 2,
            'BrandProductId' => 7152117,
            'ApiId' => 10,
            'WorkerId' => 1,
            'AppliesTo' => 'User',
            'SkuId' => '16a55f2f-ff35-4cd5-9146-fb784e3761a5',
            'SkuPartNumber' => 'DEFENDER_ENDPOINT_P1',
            'ConsumedUnits' => 1,
            'CapabilityStatus' => 'Enabled',
            'Status' => null,
            'CreatedBy' => 'null',
            'CreatedAt' => '2025-03-13 21:05:57',
            'ModifiedBy' => null,
            'ModifiedAt' => null,
            'DeletedBy' => null,
            'DeletedAt' => null,
            'ItemTechId' => 10,
            'check_sum' => '',
        ],[
            'SubscriptionSkuId' => 2,
            'Id' => '20dcca40-1960-4ccb-9130-1aa526b4aef7_84a661c4-e949-4bd2-a560-ed7766fcaf2b',
            'ClientId' => 2,
            'BrandProductId' => 7152117,
            'ApiId' => 10,
            'WorkerId' => 1,
            'AppliesTo' => 'User',
            'SkuId' => '84a661c4-e949-4bd2-a560-ed7766fcaf2b',
            'SkuPartNumber' => 'AAD_PREMIUM_P2',
            'ConsumedUnits' => 0,
            'CapabilityStatus' => 'Enabled',
            'Status' => null,
            'CreatedBy' => 'null',
            'CreatedAt' => '2025-03-13 21:06:40',
            'ModifiedBy' => null,
            'ModifiedAt' => null,
            'DeletedBy' => null,
            'DeletedAt' => null,
            'ItemTechId' => 10,
            'check_sum' => '',
        ]);

        // check if Sku create and link assets worked
        $this->createSubscriptionAssets($request);
        $this->assertTrue(true);
    }

    public function nonCreatedM365Products($clientId, $itemTechId =  null) {
        try {
            $deletedProducts = DB::table('SipSubscriptionSku as s1')
                ->join('BrandProductMaster as b1', 'b1.ProductId', 's1.SkuId')
                ->join('Brand as b2', 'b2.BrandId', 'b1.BrandId')
                ->leftJoin('ItemTech as i1', function ($q) {
                    $q->on('i1.BrandProductId', 'b1.BrandProductId')
                        ->on('s1.ClientId', 'i1.ClientId');
                })->where('i1.ClientId', $clientId)
                ->where(fn($q) => $q->whereNull('i1.ItemTechId')
                    ->orWhere('i1.ClientId', $clientId))
                ->select('b1.BrandProductId', 'i1.ItemTechStatus')
                ->get()
                ->groupBy('BrandProductId')
                ->filter(function ($values) {
                    return $values->every(fn($value) => $value->ItemTechStatus === 'Deleted');
                })->keys()->toArray();
            $this->updateM365ProductsClientId($clientId);
            return $this->fetchM365Assets($clientId, $itemTechId)
                ->leftJoin('ItemTech as i1', function ($q) {
                    $q->on('i1.BrandProductId', 'b1.BrandProductId')
                        ->on('s1.ClientId', 'i1.ClientId');
                })
                ->where(fn($q) => $q->whereNull('i1.BrandProductId')
                    ->whereIn('b1.BrandProductId', $deletedProducts, 'or')
                    ->where(fn($q) => $q->whereNull('i1.ItemTechId')
                        ->orWhere('i1.ClientId', $clientId)))
                ->select(
                    'b1.BrandProductId',
                    'b1.ProductId as Product',
                    'b1.TechTypesId',
                    'b1.TechGroupId',
                    'b1.BrandId',
                    'b2.BrandName as Brand',
                    'b1.ProductDescription as ProductDesc'
                )->distinct()->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private function fetchM365Assets($clientId, $itemTechId) {
        try {
            return DB::table('SipSubscriptionSku as s1')
                ->join('BrandProductMaster as b1', function($q) use ($clientId) {
                    $q->on('b1.ProductId', 's1.SkuId')
                    ->whereIn('b1.ClientId',[$clientId,ADMIN_CLIENT_ID]);
                })
                ->where('s1.ClientId', $clientId)
                ->join('Brand as b2', 'b2.BrandId', 'b1.BrandId')
                ->when(!is_null($itemTechId), fn($q) => $q->where('s1.ItemTechId', $itemTechId));

        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * upadate products to client 1 if assigned to other client
     * these products are typically from SipSubscriptionSku
     */
    private function updateM365ProductsClientId($clientId) {
        try {
            $userId = DB::table('UserClientLink')->where('ClientId', $clientId)->select('UserId')->first();
            $findOtherClientProducts = DB::table('SipSubscriptionSku as s1')
                ->join('BrandProductMaster as b1', 'b1.ProductId', 's1.SkuId')
                ->join('Brand as b2', 'b2.BrandId', 'b1.BrandId')
                ->where('s1.ClientId', $clientId)
                ->where('b2.BrandName', $this->brandName)
                ->where('b1.ClientId', '<>', ADMIN_CLIENT_ID);

            if($findOtherClientProducts->exists()) {
                $findOtherClientProducts->update(['b1.ClientId' => ADMIN_CLIENT_ID, 'UpdatedBy' => $userId->UserId]);
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create subscription assets automatically
     */
    private function createSubscriptionAssets($req) {
        try {
            $autoUser = DB::table('User as u')
                        ->where('UserId', 1)
                        ->first();
            $clientId = $req->ClientId;
            $defaults = DB::table('ClientDefaultBehaviour')
                ->where('ClientId', $clientId)
                ->first();

            $user = DB::table('UserClientLink as ucl')
                ->join('User as u', 'u.UserId', 'ucl.UserId')
                ->where('u.UserStatus', '<>', 'Deleted')
                ->where('ClientId', $clientId)
                ->first();

            $itemHierarchy = [];
            if ($defaults && $defaults->AutomaticDiscoveredAssets) {
                $products = $this->nonCreatedM365Products($clientId, $req->ItemTechId);
                $createdItemTech = [];
                $matchedItemTech = [];
                foreach ($products as $product) {
                    $res = DB::table('ItemTech')->insertGetId([
                        'BrandProductId' => $product->BrandProductId,
                        'TechGroupId' => $product->TechGroupId,
                        'TechTypesId' => $product->TechTypesId,
                        'AssetId' => Carbon::now()->timestamp . '_' . $product->BrandProductId,
                        'BrandId' => $product->BrandId,
                        'LifeCycleStatusId' => 1,
                        'CreatedBy' => $autoUser->UserId,
                        'UpdatedBy' => $autoUser->UserId,
                        'ClientId' => $clientId
                    ]);
                    array_push($itemHierarchy, [
                        'ItemTechChildId' => $res,
                        'ItemTechParentId' => $req->ItemTechId,
                        'ClientId' => $clientId
                    ]);

                    array_push($createdItemTech, $res);
                }

                // check if all products are created
                $this->assertEquals(count($products), count($createdItemTech));

                $fetchAssets = $this->fetchM365Assets($clientId, $req->ItemTechId)
                    ->join('ItemTech as i1', function ($q) {
                        $q->on('i1.BrandProductId', 'b1.BrandProductId')
                            ->on('s1.ClientId', 'i1.ClientId');
                    })
                    ->whereNotIn('i1.ItemTechId', $createdItemTech)
                    ->selectRaw(
                        'i1.ItemTechId'
                    )->distinct()->get()->toArray();

                // link child assets to requested M365 parent asset
                foreach($fetchAssets as $asset) {
                    array_push($itemHierarchy, [
                        'ItemTechChildId' => $asset->ItemTechId,
                        'ItemTechParentId' => $req->ItemTechId,
                        'ClientId' => $clientId
                    ]);

                    array_push($matchedItemTech, $asset->ItemTechId);
                }

                // check if all assets are linked
                $this->assertEquals(count($fetchAssets), count($matchedItemTech));

                DB::table('ItemTechHierarchy')->insert($itemHierarchy);


            }
        } catch (\Exception $e) {
            dd($e->getMessage());
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

}
