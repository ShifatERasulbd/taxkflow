<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
class Company extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;
       protected $fillable = [
        'name',
       
    ];
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
      public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('company')
          ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

}
  