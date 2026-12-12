<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

final class UserSerializationTest extends TestCase
{
    public function test_admin_login_payload_excludes_password_hashes_and_remember_token(): void
    {
        $public = [
            'User_Id' => 'TEST-1',
            'User_Name' => 'Test Admin',
            'Email' => 'admin@example.test',
            'Status' => 1,
            'No_Login' => 0,
        ];
        $user = new User();
        $user->setRawAttributes($public + [
            'Password' => 'synthetic-hash',
            'password' => 'synthetic-lowercase-hash',
            'remember_token' => 'synthetic-token',
        ]);

        self::assertSame('synthetic-hash', $user->Password);
        self::assertSame($public, $user->toArray());
        self::assertSame($public, json_decode($user->toJson(), true, flags: JSON_THROW_ON_ERROR));
    }
}
