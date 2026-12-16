<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Departments extends Model
{
    protected $fillable = ['name', 'manager_id', 'current_manager_id', 'minimum_presence'];
}
