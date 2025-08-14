<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class TechAttributes extends Model
{
    protected $table = 'TechAttributes';
    protected $primaryKey = 'TechAttributesId';

     /** ATTRIBNUTE CONST NAMES **/
     const SERIAL_NO = 'Serial Number';
     const COMPUTER_HOSTNAME = 'Computer/Host Name';
     const MAC_ADDRESS = 'Mac Address';
     const PRODUCT_VERSION = 'Product Version';

     /** CCM ATTRIBUTE NAME */
     const RESOURCE_ATTRIBUTE_NAME = 'Resource';
     const VERIFIED_DATE_ATTRIBUTE_NAME = 'Verified Date';
}
