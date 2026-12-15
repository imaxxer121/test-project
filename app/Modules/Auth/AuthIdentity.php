<?php

namespace App\Modules\Auth;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $user_id
 * @property AuthChannel $channel
 * @property string $external_id
 */
#[Fillable(['user_id', 'channel', 'external_id'])]
final class AuthIdentity extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['channel' => AuthChannel::class];
    }
}
