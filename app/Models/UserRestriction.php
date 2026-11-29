<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class UserRestriction extends Model
{
 protected $fillable=['user_id','admin_id','type','reason','starts_at','expires_at','lifted_at','lifted_by'];
 protected function casts():array{return ['starts_at'=>'datetime','expires_at'=>'datetime','lifted_at'=>'datetime'];}
 public function user(){return $this->belongsTo(User::class);}
 public function admin(){return $this->belongsTo(User::class,'admin_id');}
 public function liftedBy(){return $this->belongsTo(User::class,'lifted_by');}
 public function appeals(){return $this->hasMany(BanAppeal::class,'restriction_id');}
}
