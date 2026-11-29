<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{User,AuditLog};
use Illuminate\Http\Request;

class UserManagementController extends Controller
{
    public function index(Request $request)
    {
        $users=User::where('role','student')->withCount(['reportsReceived','restrictions'])->when($request->search,function($q,$s){$q->where(function($x)use($s){$x->where('name','like',"%$s%")->orWhere('nim','like',"%$s%")->orWhere('email','like',"%$s%");});})
            ->when($request->faculty,fn($q,$v)=>$q->where('faculty',$v))->when($request->study_program,fn($q,$v)=>$q->where('study_program',$v))
            ->when($request->entry_year,fn($q,$v)=>$q->where('entry_year',$v))->when($request->account_status,fn($q,$v)=>$q->where('account_status',$v))
            ->when($request->verification_status,fn($q,$v)=>$q->where('verification_status',$v))->latest()->paginate(15)->withQueryString();
        $faculties=User::whereNotNull('faculty')->distinct()->pluck('faculty');$programs=User::whereNotNull('study_program')->distinct()->pluck('study_program');
        $years=User::whereNotNull('entry_year')->distinct()->orderByDesc('entry_year')->pluck('entry_year');
        return view('admin.users.index',compact('users','faculties','programs','years'));
    }
    public function show(User $user){$user->load(['verifications.reviewer','restrictions.admin','restrictions.appeals','reportsReceived.reporter']);return view('admin.users.show',['user'=>$user]);}
    public function status(Request $request,User $user)
    {
        $request->validate(['account_status'=>'required|in:active,suspended,banned']);
        $before=$user->account_status;$user->update(['account_status'=>$request->account_status]);
        AuditLog::create(['admin_id'=>$request->user()->id,'action'=>'Changed user account status','subject_type'=>User::class,'subject_id'=>$user->id,'changes'=>['from'=>$before,'to'=>$request->account_status],'ip_address'=>$request->ip()]);
        return back()->with('success','Status akun pengguna berhasil diperbarui.');
    }
    public function destroy(Request $request,User $user)
    {
        $user->delete();AuditLog::create(['admin_id'=>$request->user()->id,'action'=>'Deleted user','subject_type'=>User::class,'subject_id'=>$user->id,'ip_address'=>$request->ip()]);
        return redirect()->route('admin.users.index')->with('success','Pengguna berhasil dihapus.');
    }
}
