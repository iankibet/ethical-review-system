<?php

namespace App\Streams\Admin;

use App\Models\User;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;

#[Permission('users')]
class UsersStream extends Stream
{
    #[Permission('users.list')]
    public function list(): Response
    {
        return $this->accounts()
            ->tableResponse(['name', 'email', 'phone', 'role']);
    }

    #[Permission('users.list')]
    public function clients(): Response
    {
        return $this->accounts()
            ->where('role', 'client')
            ->doesntHave('independentReviewer')
            ->tableResponse(['name', 'email', 'phone']);
    }

    /** @return Builder<User> */
    private function accounts(): Builder
    {
        return User::query()->select(['id', 'name', 'email', 'phone', 'role', 'created_at']);
    }
}
