<?php

namespace Tests\Unit;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\DatabaseSeeder;
use App\Http\Requests\LocationRequest;
use Illuminate\Support\Facades\Validator;

class IPSubnetTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = DatabaseSeeder::class;
    protected $user;

    /**
     * set up basic subscription service
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $user = getUserAndAdminUser();
        $this->user = $user['user'];
        $this->actingAs($this->user);
    }

    /**
     * Test that the IPSubnet validation rule returns the correct error message
     * when an invalid IP subnet is provided
     *
     * @return void
     */
    public function testIPSubnetValidationMessage()
    {
        // Create a request with invalid IP subnet format
        $data = [
            'LocationTypeName' => 'Test Location',
            'Country' => 'US',
            'Type' => 'Create',
            'IPSubnets' => ['192.168.1.256/24'] // Invalid IP subnet (256 is not valid in an octet)
        ];

        // Create a mock request with POST method
        $request = new LocationRequest();
        $request->setMethod('POST');
        $request->merge($data);

        // Get the rules from the request
        $rules = $request->rules();

        // Create a validator with the rules
        $validator = Validator::make($data, $rules);

        // Check if validation fails
        $this->assertFalse($validator->passes());

        // Get the validation errors
        $errors = $validator->errors();

        // Check if the IPSubnets field has an error
        $this->assertTrue($errors->has('IPSubnets'));

        // Get the expected error message from the language file
        $expectedMessage = "Invalid input for 192.168.1.256/24. Please enter a valid IP subnet in the format ‘X.X.X.X/Y’. See our guide here for any questions.";

        // Check if the error message matches the expected message
        $this->assertEquals($expectedMessage, $errors->first('IPSubnets'));
    }
}
