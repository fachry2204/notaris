<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProfileController extends Controller
{
    private function account(Request $request): array {
        $source = $request->session()->get('auth_user.source'); $id = $request->session()->get('auth_user.id');
        abort_unless(in_array($source, ['admin','user'], true) && $id, 403);
        $account = DB::table($source)->where('id', $id)->where('isActive', true)->first(); abort_unless($account, 403);
        return [$source, $id, $account];
    }
    public function show(Request $request) {
        [$source, $id, $account] = $this->account($request);
        $photo = $source === 'user' ? DB::table('staff')->where('userId', $id)->value('photoPath') : $account->photoPath;
        return Inertia::render('Profile/Show', ['mustChangePassword' => (bool) $request->session()->get('auth_user.mustChangePassword'), 'profile' => ['fullName'=>$account->fullName, 'email'=>$account->email, 'phone'=>$account->phone, 'username'=>$account->username, 'role'=>$account->role, 'photoPath'=>$photo], 'deletePin' => app(\App\Services\DeletePin::class)->isHolder($request->session()->get('auth_user')) ? ['isSet' => !empty($account->deletePinHash)] : null]);
    }
    public function update(Request $request) {
        [$source, $id, $account] = $this->account($request);
        $data = $request->validate(['fullName'=>'required|string|max:255','email'=>'required|email|max:255','phone'=>'nullable|string|max:30','photo'=>'nullable|image|max:5120','current_password'=>'nullable|string','password'=>'nullable|string|min:8|confirmed']);
        foreach (['admin','user'] as $table) foreach (['email','phone'] as $field) {
            if (!empty($data[$field]) && DB::table($table)->where($field, $data[$field])->when($table === $source, fn($q) => $q->where('id','<>',$id))->exists()) throw ValidationException::withMessages([$field=>'Data sudah digunakan akun lain.']);
        }
        $mustChange = (bool) $request->session()->get('auth_user.mustChangePassword');
        if ($mustChange && empty($data['password'])) throw ValidationException::withMessages(['password'=>'Anda wajib mengganti password awal sebelum melanjutkan.']);
        if (!empty($data['password'])) {
            if ($data['password'] === StaffController::DEFAULT_PASSWORD || (!empty($data['current_password']) && $data['password'] === $data['current_password'])) throw ValidationException::withMessages(['password'=>'Password baru harus berbeda dari password sebelumnya dan bukan password awal.']);
            $hash = preg_replace('/^\\$2[ab]\\$/', '$2y$', $account->passwordHash);
            if (empty($data['current_password']) || !password_verify($data['current_password'], $hash)) throw ValidationException::withMessages(['current_password'=>'Password saat ini tidak sesuai.']);
        }
        $photo = $request->hasFile('photo') ? $request->file('photo')->store('uploads/staff','public_root') : null;
        if ($request->hasFile('photo') && ! $photo) throw ValidationException::withMessages(['photo'=>'Foto tidak dapat disimpan.']);
        DB::transaction(function() use($source,$id,$data,$photo,$mustChange) {
            $payload=['fullName'=>$data['fullName'],'email'=>$data['email'],'phone'=>$data['phone']??null,'updatedAt'=>now()];
            if (!empty($data['password'])) { $payload['passwordHash']=Hash::make($data['password']); if ($source === 'user') $payload['must_change_password']=false; }
            if ($photo && $source === 'admin') $payload['photoPath']='/'.$photo;
            DB::table($source)->where('id',$id)->update($payload);
            if ($photo && $source === 'user') {
                $staff=DB::table('staff')->where('userId',$id)->first();
                if ($staff) DB::table('staff')->where('id',$staff->id)->update(['photoPath'=>'/'.$photo,'updatedAt'=>now()]);
                else DB::table('staff')->insert(['id'=>'staff-'.Str::lower(Str::random(12)),'userId'=>$id,'photoPath'=>'/'.$photo,'attendance_enabled'=>false,'payroll_enabled'=>false,'createdAt'=>now(),'updatedAt'=>now()]);
            }
        });
        foreach (['fullName','email'] as $field) $request->session()->put('auth_user.'.$field,$data[$field]);
        if (!empty($data['password'])) $request->session()->put('auth_user.mustChangePassword', false);
        return back()->with('success','Profil berhasil diperbarui.');
    }
    public function updateDeletePin(Request $request) {
        [$source, $id, $account] = $this->account($request);
        abort_unless(app(\App\Services\DeletePin::class)->isHolder($request->session()->get('auth_user')), 403);
        $data = $request->validate(['pin_current_password'=>'required|string','delete_pin'=>'required|digits:6|confirmed'], [
            'pin_current_password.required'=>'Masukkan password akun untuk mengubah PIN.',
            'delete_pin.required'=>'PIN wajib diisi.', 'delete_pin.digits'=>'PIN harus 6 angka.', 'delete_pin.confirmed'=>'Konfirmasi PIN tidak sama.',
        ]);
        $hash = preg_replace('/^\\$2[ab]\\$/', '$2y$', $account->passwordHash);
        if (!password_verify($data['pin_current_password'], $hash)) throw ValidationException::withMessages(['pin_current_password'=>'Password tidak sesuai.']);
        if (password_verify($data['delete_pin'], $hash)) throw ValidationException::withMessages(['delete_pin'=>'PIN harus berbeda dari password.']);
        DB::table($source)->where('id', $id)->update(['deletePinHash'=>Hash::make($data['delete_pin']), 'updatedAt'=>now()]);
        return back()->with('success','PIN hapus berhasil disimpan.');
    }
}
