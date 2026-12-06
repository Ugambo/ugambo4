<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffNextOfKin extends Model
{
    protected $table = 'staff_next_of_kin';

    protected $fillable = ['name', 'relationship', 'phone', 'address'];
}
