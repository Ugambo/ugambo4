<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffQualification extends Model
{
    protected $fillable = ['qualification', 'course', 'institution', 'year_obtained'];
}
