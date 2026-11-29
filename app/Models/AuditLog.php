<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AuditLog extends Model{protected $fillable=['admin_id','action','subject_type','subject_id','changes','ip_address'];protected function casts():array{return ['changes'=>'array'];}public function admin(){return $this->belongsTo(User::class,'admin_id');}}
