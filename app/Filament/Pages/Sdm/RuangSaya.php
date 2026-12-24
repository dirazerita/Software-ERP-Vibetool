<?php

namespace App\Filament\Pages\Sdm;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Erp\Pick;
use App\Exceptions\BizException;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\Payslip;
use App\Models\Task;
use App\Models\TrainingParticipant;
use App\Services\ApprovalService;
use App\Services\HrService;
use App\Support\Photo;
use App\Support\Tenant;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;

class RuangSaya extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-circle';

    protected static ?string $slug = 'ruang-saya';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Saya';

    public static int $order = 1;

    public static string $label = 'Ruang saya';

    protected string $view = 'erp.saya';

    public static function canAccess(): bool
    {
        // Setiap pengguna boleh melihat datanya sendiri.
        return auth()->check();
    }

    public function absen(?float $lat = null, ?float $lng = null, ?float $akurasi = null, ?string $foto = null): void
    {
        Act::try(function () use ($lat, $lng, $akurasi, $foto) {
            $me = $this->saya() ?? throw new BizException('Akun Anda belum dihubungkan ke data karyawan.');
            $a = HrService::clock($me, $lat, $lng, 'web', null, Photo::store($foto, 'absen'), $akurasi);
            Notification::make()->title($a->check_out ? 'Absen pulang '.$a->check_out->format('H:i') : 'Absen masuk '.$a->check_in->format('H:i'))->success()->send();
        });
    }

    public function saya(): ?Employee
    {
        return Employee::with('shift', 'department', 'position')->where('user_id', auth()->id())->where('status', 'aktif')->first();
    }

    protected function getHeaderActions(): array
    {
        $me = fn () => $this->saya() !== null;

        return [
            Act::make('cuti', 'Ajukan cuti', 'heroicon-m-paper-airplane', fn (array $data) => HrService::requestLeave(['employee_id' => $this->saya()->id] + $data) ? 'Pengajuan cuti dikirim.' : null, null, 'primary', [
                Select::make('leave_type_id')->label('Jenis')->options(fn () => LeaveType::pluck('name', 'id'))->required(), DatePicker::make('starts_at')->label('Mulai')->required(), DatePicker::make('ends_at')->label('Sampai')->required(), Textarea::make('reason')->label('Alasan')->required(),
            ])->visible($me),
            Act::make('lembur', 'Ajukan lembur', 'heroicon-m-moon', function (array $data) {
                $o = OvertimeRequest::create(['employee_id' => $this->saya()->id, 'status' => 'menunggu'] + $data);
                ApprovalService::request($o, 'lembur', (float) $o->hours);
            }, 'Pengajuan lembur dikirim.', 'gray', [DatePicker::make('date')->label('Tanggal')->default(now())->required(), TextInput::make('hours')->label('Jam')->numeric()->minValue(0.5)->maxValue(12)->required(), Toggle::make('is_holiday')->label('Hari libur'), Textarea::make('reason')->label('Pekerjaan')->required()])->visible($me),
            Act::make('klaim', 'Klaim biaya', 'heroicon-m-receipt-refund', function (array $data) {
                $c = ExpenseClaim::create(['employee_id' => $this->saya()->id, 'date' => $data['date'], 'description' => $data['description'], 'receipt' => $data['receipt'] ?? null, 'total' => $data['amount']]);
                $c->lines()->create(['description' => $data['description'], 'amount' => $data['amount'], 'account_id' => $data['account_id']]);
                ApprovalService::request($c, 'klaim', (float) $data['amount']);
            }, 'Klaim dikirim.', 'gray', [DatePicker::make('date')->label('Tanggal')->default(now())->required(), Pick::accounts('account_id', 'Jenis biaya', ['beban'])->required(), TextInput::make('description')->label('Keperluan')->required(), TextInput::make('amount')->label('Jumlah')->numeric()->minValue(1)->prefix('Rp')->required(), FileUpload::make('receipt')->label('Bukti')->disk('local')->directory(fn () => 'berkas/'.Tenant::id())->acceptedFileTypes(['image/*', 'application/pdf'])->maxSize(10240)])->visible($me),
        ];
    }

    protected function getViewData(): array
    {
        $e = $this->saya();
        if (! $e) {
            return ['e' => null];
        }

        return [
            'e' => $e, 'hari' => Attendance::where('employee_id', $e->id)->where('date', now()->format('Y-m-d'))->first(), 'sisa' => HrService::leaveBalance($e), 'lokasi' => ! empty(Tenant::setting('hr.office')['lat']), 'foto' => (bool) Tenant::setting('hr.selfie', false),
            'absensi' => Attendance::where('employee_id', $e->id)->latest('date')->limit(10)->get(), 'cuti' => LeaveRequest::with('leaveType')->where('employee_id', $e->id)->latest('id')->limit(5)->get(),
            'klaim' => ExpenseClaim::where('employee_id', $e->id)->latest('id')->limit(5)->get(), 'slip' => Payslip::with('payrollRun')->where('employee_id', $e->id)->whereHas('payrollRun', fn ($q) => $q->where('status', '!=', 'draft'))->latest('id')->limit(12)->get(),
            'tugas' => Task::with('project')->where('employee_id', $e->id)->whereNotIn('status', ['selesai', 'batal'])->orderBy('due_date')->limit(10)->get(), 'umum' => Announcement::where('published_at', '<=', now())->latest('published_at')->limit(5)->get(),
            'latihan' => TrainingParticipant::with('training')->where('employee_id', $e->id)->latest('id')->limit(5)->get(),
        ];
    }
}
