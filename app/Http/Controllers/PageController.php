<?php
namespace App\Http\Controllers;
class PageController extends Controller {
 public function dashboard(){return view('pages.dashboard');}
 public function show(string $page){abort_unless(in_array($page,['matching','friends','messages','profile','settings']),404);$data=[];if(in_array($page,['settings','matching'],true)){$data['preferences']=\Illuminate\Support\Facades\DB::table('user_preferences')->where('user_id',auth()->id())->first();}return view('pages.'.$page,$data);}
}
