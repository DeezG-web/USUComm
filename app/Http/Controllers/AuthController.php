<?php
namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
class AuthController extends Controller {
 public function loginForm(){return view('auth.login');}
 public function registerForm(){return view('auth.register');}
 public function login(Request $r){
  $data=$r->validate(['email'=>'required|email','password'=>'required']);
  if(!Auth::attempt($data,$r->boolean('remember')))return back()->withErrors(['email'=>'Email atau password belum tepat.'])->onlyInput('email');
  if(Auth::user()->account_status==='suspended'||Auth::user()->account_status==='banned'){
   $status=Auth::user()->account_status;Auth::logout();return back()->withErrors(['email'=>"Akun Anda berstatus $status."])->onlyInput('email');
  }
  $r->session()->regenerate();
  if(Auth::user()->isAdmin())return redirect()->intended('/admin');
  return redirect()->intended('/dashboard');
 }
 public function register(Request $r){
  $d=$r->validate(['name'=>'required|string|max:100','email'=>'required|email|unique:users','nim'=>'required|string|max:30|unique:users','faculty'=>'nullable|string|max:120','study_program'=>'nullable|string|max:120','entry_year'=>'nullable|integer|min:2000|max:2100','password'=>['required','confirmed',Password::min(8)]]);
  $d['verification_status']='pending';$d['account_status']='active';
  $u=User::create($d);
  \App\Models\StudentVerification::create(['user_id'=>$u->id,'status'=>'pending','submitted_at'=>now()]);
  Auth::login($u);$r->session()->regenerate();return redirect('/dashboard');
 }
 public function logout(Request $r){Auth::logout();$r->session()->invalidate();$r->session()->regenerateToken();return redirect('/login');}
}
