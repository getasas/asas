<?php

declare(strict_types=1);

namespace Modules\Favorites\Testing;

use App\Models\User;
use Modules\Favorites\Contracts\FavoriteType;
use Modules\Favorites\Support\FavoriteTypes;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * For favorites tests in a TestCase with RefreshDatabase. The registry is static, so a test that changes it calls
 * isolateTypes() in setUp() and restoreTypes() in tearDown().
 */
trait FavoritesHelpers
{
    /** @var array<string, FavoriteType> */
    private array $typesBefore = [];

    protected function isolateTypes(FavoriteType ...$only): void
    {
        $this->typesBefore = FavoriteTypes::all();
        $this->useTypes(...$only);
    }

    protected function useTypes(FavoriteType ...$types): void
    {
        array_map(FavoriteTypes::forget(...), FavoriteTypes::aliases());
        array_map(FavoriteTypes::register(...), $types);
    }

    protected function restoreTypes(): void
    {
        $this->useTypes(...array_values($this->typesBefore));
    }

    protected function api(string $method, string $path, ?User $as, array $data = [], array $headers = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data, $headers);
    }

    protected function member(array $extra = []): User
    {
        return User::query()->create($extra + [
            'full_name' => 'Sara Ali', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ]);
    }
}
