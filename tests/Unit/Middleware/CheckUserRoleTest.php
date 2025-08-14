<?php

namespace Tests\Unit\Middleware;

use App\Http\Middleware\CheckUserRole;
use App\Models\User\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Mockery;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class CheckUserRoleTest extends TestCase
{
    private const TEST_URL = '/test';
    protected CheckUserRole $middleware;

    protected function setUp(): void
    {
        parent::setUp();
        $this->middleware = new CheckUserRole();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function mockUserWithRole(string $roleName): object
    {
        $user = Mockery::mock('App\Models\User');
        $user->id = 1;
        $user->shouldReceive('load')->with('role.userRole')->andReturnSelf();

        // Just use a simple object or set the property directly on the mock
        $userRole = new \stdClass();
        $userRole->UserRoleName = $roleName;

        $role = new \stdClass();
        $role->userRole = $userRole;

        $user->role = $role;

        return $user;
    }

    /** @test */
    public function it_allows_smartcreator_role_to_pass(): void
    {
        Auth::shouldReceive('guard')->with('api')->andReturnSelf();
        Auth::shouldReceive('user')->andReturn($this->mockUserWithRole(UserRole::SMARTCREATOR));
        $request = Request::create(self::TEST_URL, 'GET');
        $response = $this->middleware->handle($request, fn() => 'passed');

        $this->assertEquals('passed', $response);
    }

    /** @test */
    public function it_denies_non_smartcreator_with_forbidden_response(): void
    {
        Auth::shouldReceive('guard')->with('api')->andReturnSelf();
        Auth::shouldReceive('user')->andReturn($this->mockUserWithRole('regular_user'));
        $request = Request::create(self::TEST_URL, 'GET');
        $request->merge(['ClientId' => 123]);
        $request->merge(['ClientId' => 123]);
        $request->merge(['UI' => true]);
        $response = $this->middleware->handle($request, fn() => new JsonResponse('passed'));


        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        $this->assertEquals(['message' => [__('message.forbidden')]], $response->getData(true));
    }

    /** @test */
    public function it_denies_unauthenticated_user_with_unauthorized_response(): void
    {
        Auth::shouldReceive('guard')->with('api')->andReturnSelf();
        Auth::shouldReceive('user')->andReturn(null);

        $request = Request::create('/test', 'GET');
        $request->merge(['ClientId' => 123]);
        $response = $this->middleware->handle($request, fn() => 'passed');

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        $this->assertEquals(['message' => [__('message.unauthorized')]], $response->getData(true));
    }

    /** @test */
    public function it_denies_smartcreator_if_ui_param_is_present(): void
    {
        Auth::shouldReceive('guard')->with('api')->andReturnSelf();
        Auth::shouldReceive('user')->andReturn($this->mockUserWithRole(UserRole::SMARTCREATOR));
        $request = Request::create(self::TEST_URL, 'GET');
        $request->merge(['UI' => 1]);
        $request->merge(['UI' => 1]);

        $response = $this->middleware->handle($request, fn() => 'passed');

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        $this->assertEquals(['message' => [__('message.forbidden')]], $response->getData(true));
    }
}
