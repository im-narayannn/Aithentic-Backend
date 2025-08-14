<?php

namespace App\Models\Technology;

use App\Models\Contract\Contract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class TechGroupHierarchy extends Model
{
    /**
     * @var string
     */
    protected $table = 'v_TechGroupHierarchy';


    private $filters = [];

    /**
     * @var string[]
     */
    protected $appends = [
        'productCount',
        'isParent',
        // own assets
        'QT',
        'Products',
        'TotalPartner',
        // contract own shared assets,
        'SharedQT',
        // own + child shared assest contract
        'TotalSharedQT',
        //own + child assets
        'TotalQT',
        'ChildGroups'

    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    private function products()
    {
        $this->filters = request()->get('filter');
        return $this->belongsTo(BrandProductMaster::class, 'TechGroupChildId', 'TechGroupId')
            // Brand Condition should be added here.
            ->where('ProductStatus', '!=', BrandProductMaster::DELETED)
            ->when($this->filters['Brand'], fn($q) => $q->join(
                'Brand',
                'Brand.BrandId',
                '=',
                'BrandProductMaster.BrandId'
            )->whereIn('Brand.BrandName', $this->filters['Brand']));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    private function assets()
    {
        return $this->belongsTo(ItemTech::class, 'TechGroupChildId', 'TechGroupId')
            ->whereNotIn('ItemTech.LifeCycleStatusId', [
                ItemTech::DISPOSED,
                ItemTech::NOT_REQUIRED,
            ])
            ->when($this->filters['Status'], fn($q) => $q->join(
                'LifeCycleStatus',
                'LifeCycleStatus.LifeCycleStatusId',
                '=',
                'ItemTech.LifeCycleStatusId'
            )->whereIn('LifeCycleStatus.LifeCycleStatusName', $this->filters['Status']))
            ->when($this->filters['TechType'], fn($q) => $q->join(
                'TechTypes',
                'ItemTech.TechTypesId',
                '=',
                'TechTypes.TechTypesId'
            )->whereIn('TechTypes.TechType', $this->filters['TechType']));
    }

    /**
     * @return array
     */
    public function getChildGroupsAttribute() {
        $child = DB::table('v_TechGroupHierarchy')
            ->where('TechGroupParentId', $this->TechGroupChildId)
            ->where('TechGroupStatus', 'Active')
            ->get()
            ->pluck('GroupName');

        $temp = [];
        if ($child->count() > 0) {
            $temp = $child->toArray();
            array_push($temp, $this->GroupName);
        }

        return ($child->count() > 0) ? $temp : [$this->GroupName];
    }

    /**
     * @return mixed
     */
    public function getProductCountAttribute()
    {
        return $this->products()->count();
    }

    /**
     * @return int
     */
    public function getQTAttribute()
    {
        return $this->assets()->count();
    }

    /**
     * @return int
     */
    public function getTotalQTAttribute()
    {
        return $this->assets()->count() + $this->childTotalQTMethod();
    }

    /**
     * @return bool
     */
    public function getProductsAttribute()
    {
        $child = $this->checkForChild();
        return ($child->count() > 0) ? false : true;
    }

    /**
     * @return bool
     */
    public function getIsParentAttribute()
    {
        return ($this->TechGroupParentId == null) ? false : true;
    }

    /**
     * @return mixed
     */
    public function getSharedQTAttribute()
    {
        $items = ItemTech::where('TechGroupId', $this->TechGroupChildId)
            ->whereNotIn('LifeCycleStatusId', [
                ItemTech::DISPOSED,
                ItemTech::NOT_REQUIRED
            ])
            ->get()
            ->pluck('ItemTechId')
            ->toArray();

        $groupAssetSharedPartners = Contract::join(
            'ContractItemTech',
            'Contract.ContractId',
            '=',
            'ContractItemTech.ContractId'
        )
            ->whereIn('ContractStatusId', [
                Contract::ACTIVE,
                Contract::CANCEL_REQUEST,
                Contract::ACCEPTED
            ])
            ->where('ClientIdTo', auth('api')->user()->userClientLink->ClientId)
            ->where('ContractItemTech.ContractItemTechStatus', 'Active')
            ->whereIn('ContractItemTech.ItemTechId', $items)
            ->get();

        return $groupAssetSharedPartners->count();
    }


    /**
     * @return mixed
     */
    public function getTotalSharedQTAttribute()
    {
        return $this->getSharedQTAttribute() + $this->childSharedAssetCount();
    }

    /**
     * @return void
     */
    public function getTotalPartnerAttribute()
    {
        return $this->getTotalPartnerWithoutChild();
    }

    /**
     * @return mixed
     */
    private function childTotalQTMethod()
    {
        $childsGroupId = $this->checkForChild();

        return ItemTech::whereIn('TechGroupId', $childsGroupId)
            ->whereNotIn('ItemTech.LifeCycleStatusId', [
                ItemTech::DISPOSED,
                ItemTech::NOT_REQUIRED
            ])
            ->get()
            ->pluck('ItemTechId')
            ->count();
    }

    /**
     * @return mixed
     */
    private function childSharedAssetCount() {
        $childs = $this->checkForChild();

        $items = ItemTech::whereIn('TechGroupId', $childs)
            ->whereNotIn('LifeCycleStatusId', [
                ItemTech::DISPOSED,
                ItemTech::NOT_REQUIRED
            ])
            ->get()
            ->pluck('ItemTechId')
            ->toArray();

        $groupAssetSharedPartners = Contract::join(
            'ContractItemTech',
            'Contract.ContractId',
            '=',
            'ContractItemTech.ContractId'
        )
            ->whereIn('ContractStatusId', [
                Contract::ACTIVE,
                Contract::CANCEL_REQUEST,
                Contract::ACCEPTED
            ])
            ->where('ContractItemTech.ContractItemTechStatus', 'Active')
            ->whereIn('ContractItemTech.ItemTechId', $items)
            ->get();

        return $groupAssetSharedPartners->count();
    }

    /**
     * @return void
     */
    private function getTotalPartnerWithoutChild()
    {
        $techGroupChild = $this->checkForChild();
        return $this->getTotalPartner($techGroupChild->toArray());
    }

    /**
     * @return \Illuminate\Support\Collection
     */
    private function checkForChild() {
        return DB::table('v_TechGroupHierarchy')
            ->where('TechGroupParentId', $this->TechGroupChildId)
            ->where('TechGroupStatus', 'Active')
            ->get()
            ->pluck('TechGroupChildId');
    }

    /**
     * @return void
     */
    private function getTotalPartner($techGroupChild = array()) {
        array_push($techGroupChild, $this->TechGroupChildId);

        $items = ItemTech::whereIn('TechGroupId', $techGroupChild)
            ->whereNotIn('LifeCycleStatusId', [
                ItemTech::DISPOSED,
                ItemTech::NOT_REQUIRED
            ])
            ->whereIn('BrandId', function ($query) {
                $query->select('BrandId')
                    ->from('CompanyBrand')
                    ->where('CompanyId', auth('api')->user()->userClientLink->CompanyId);
            })
            ->selectRaw('COUNT(Distinct(ClientId)) as PartnerCount')
            ->get()
            ->toArray();

        return ($items[0]['PartnerCount'] > 0)
            ? $items[0]['PartnerCount'] + 1
            : $items[0]['PartnerCount'];
    }

    /**
     * @return array
     */
    public function toArray()
    {
        $attributes = $this->attributesToArray();
        return array_merge($attributes, $this->relationsToArray());
    }
}
