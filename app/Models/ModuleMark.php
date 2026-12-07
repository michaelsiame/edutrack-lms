<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A mark out of 100 for one module, entered on the course mark sheet. */
class ModuleMark extends Model
{
    protected $fillable = ['enrollment_id', 'module_id', 'score', 'entered_by'];

    protected $casts = ['score' => 'decimal:2'];

    public function enrollment()
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function module()
    {
        return $this->belongsTo(Module::class);
    }
}
