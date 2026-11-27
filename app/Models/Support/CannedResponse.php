<?php

namespace App\Models\Support;

use Illuminate\Database\Eloquent\Model;

class CannedResponse extends Model
{
    protected $table = 'support_canned_responses';

    protected $fillable = ['title', 'body', 'active', 'created_by'];

    protected $casts = ['active' => 'boolean'];
}
