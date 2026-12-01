<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{User,UserRestriction,BanAppeal,AuditLog,SystemSetting};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class RestrictionController extends Controller
{
    public function index(Request $request)
    {
        $restrictions=UserRestriction::with(['user','admin','liftedBy','appeals'])->when($request->search,function($q,$s){$q->whereHas('user',fn($u)=>$u->where('name','like',"%$s%")->orWhere('nim','like',"%$s%")->orWhere('email','like',"%$s%"));})
            ->when($request->type,fn($q,$v)=>$q->where('type',$v))->latest()->paginate(15)->withQueryString();
        $users=User::where('role','student')->orderBy('name')->get(['id','name','nim']);
        $appeals=BanAppeal::with(['user','restriction','reviewer'])->latest()->paginate(10,['*'],'appeals')->withQueryString();
        $defaultBanDays=max(1,(int) SystemSetting::getValue('temporary_ban_default', 7));
        return view('admin.bans.index',compact('restrictions','users','appeals','defaultBanDays'));
    }
    public function store(Request $request)
    {
        $request->validate(['user_id'=>'required|exists:users,id','type'=>'required|in:warning,temporary_ban,permanent_ban','reason'=>'required|string|max:255','expires_at'=>'nullable|date|after:now']);
        $defaultBanDays=max(1,(int) SystemSetting::getValue('temporary_ban_default', 7));
        DB::transaction(function()use($request,$defaultBanDays){
            $expiresAt=$request->type==='temporary_ban'
                ? ($request->filled('expires_at') ? Carbon::parse($request->expires_at) : now()->addDays($defaultBanDays))
                : null;
            $restriction=UserRestriction::create(['user_id'=>$request->user_id,'admin_id'=>$request->user()->id,'type'=>$request->type,'reason'=>$request->reason,'starts_at'=>now(),'expires_at'=>$expiresAt]);
            $status=$request->type==='warning'?'active':($request->type==='temporary_ban'?'suspended':'banned');
            User::findOrFail($request->user_id)->update(['account_status'=>$status]);
            AuditLog::create(['admin_id'=>$request->user()->id,'action'=>'Created account restriction','subject_type'=>UserRestriction::class,'subject_id'=>$restriction->id,'changes'=>['type'=>$request->type,'reason'=>$request->reason],'ip_address'=>$request->ip()]);
        });
        return back()->with('success','Sanksi berhasil diterapkan.');
    }
    public function lift(Request $request,UserRestriction $restriction)
    {
        DB::transaction(function()use($request,$restriction){$restriction->update(['lifted_at'=>now(),'lifted_by'=>$request->user()->id]);$restriction->user->update(['account_status'=>'active']);AuditLog::create(['admin_id'=>$request->user()->id,'action'=>'Lifted account restriction','subject_type'=>UserRestriction::class,'subject_id'=>$restriction->id,'ip_address'=>$request->ip()]);});
        return back()->with('success','Pembatasan berhasil dibuka.');
    }
    public function appeal(Request $request,BanAppeal $appeal)
    {
        $request->validate(['status'=>'required|in:approved,rejected','review_note'=>'nullable|string|max:2000']);
        DB::transaction(function()use($request,$appeal){$appeal->update(['status'=>$request->status,'reviewed_by'=>$request->user()->id,'reviewed_at'=>now(),'review_note'=>$request->review_note]);if($request->status==='approved'){$appeal->restriction->update(['lifted_at'=>now(),'lifted_by'=>$request->user()->id]);$appeal->user->update(['account_status'=>'active']);}AuditLog::create(['admin_id'=>$request->user()->id,'action'=>'Reviewed ban appeal','subject_type'=>BanAppeal::class,'subject_id'=>$appeal->id,'changes'=>['status'=>$request->status],'ip_address'=>$request->ip()]);});
        return back()->with('success','Keputusan banding berhasil disimpan.');
    }

    public function appealEvidence(BanAppeal $appeal)
    {
        abort_unless($appeal->evidence_path && Storage::disk('local')->exists($appeal->evidence_path), 404);

        return Storage::disk('local')->response($appeal->evidence_path);
    }
}
