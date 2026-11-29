<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
class User extends Authenticatable {
 use Notifiable, SoftDeletes;
 protected $fillable=['name','email','nim','faculty','study_program','entry_year','password','role','permissions','account_status','verification_status','verified_at','avatar','bio'];
 protected $hidden=['password','remember_token'];
 protected function casts():array{return ['email_verified_at'=>'datetime','verified_at'=>'datetime','password'=>'hashed','permissions'=>'array'];}

 public function isAdmin(): bool { return in_array($this->role,['super_admin','admin','moderator'],true); }
 public function isSuperAdmin(): bool { return $this->role==='super_admin'; }
 public function canAdmin(string $permission): bool
 {
  if ($this->isSuperAdmin()) return true;
  return in_array($permission,$this->permissions ?? [],true);
 }
 public function verifications(){return $this->hasMany(StudentVerification::class);}
 public function restrictions(){return $this->hasMany(UserRestriction::class);}
 public function reportsSent(){return $this->hasMany(Report::class,'reporter_id');}
 public function reportsReceived(){return $this->hasMany(Report::class,'reported_user_id');}
}
