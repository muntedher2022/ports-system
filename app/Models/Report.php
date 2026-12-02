<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    /**
     * نموذج افتراضي لتصنيف سجلات التدقيق فقط - لا يسمح بالتعيين الجماعي
     *
     * @var array<int, string>
     */
    protected $fillable = [];
}
