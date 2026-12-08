<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('units_of_measure')]
#[Fillable(['code', 'name', 'description'])]
class UnitOfMeasure extends Model
{
}
