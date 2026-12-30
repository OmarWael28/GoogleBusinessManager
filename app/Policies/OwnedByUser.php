<?php
namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/** The single ownership rule. Foreign records answer 404 so their existence is not revealed. */
abstract class OwnedByUser
{
    public function view(User $user, Model $model): Response { return $this->owns($user, $model); }
    public function update(User $user, Model $model): Response { return $this->owns($user, $model); }
    public function delete(User $user, Model $model): Response { return $this->owns($user, $model); }

    private function owns(User $user, Model $model): Response
    {
        return (int) $model->getAttribute('user_id') === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
