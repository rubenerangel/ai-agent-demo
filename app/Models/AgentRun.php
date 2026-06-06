<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgentRun extends Model
{
    protected $fillable = ['case', 'lang', 'outcome', 'trace'];
}
