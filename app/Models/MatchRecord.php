<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MatchRecord extends Model{protected $table='matches';protected $fillable=['user_id','matched_user_id'];}
