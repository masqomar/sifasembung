<?php

namespace App\Models\Core;

use App\Traits\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmsGateway extends Model
{
    use HasFactory, Filterable;
    protected $guarded = [];

    protected $casts = [
        'credential' => 'object',
    ];
}
