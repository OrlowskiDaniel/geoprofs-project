<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
class UserCredit extends Model
{
    protected $table = 'user_credits';

    protected $fillable = [
        'email',
        'password_hash'
    ];

    protected $hidden = [
        'password_hash',
    ];
}