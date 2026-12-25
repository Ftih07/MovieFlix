<?php

namespace App\Filament\Pages;

use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Rules\NoContactDetails;
use App\Services\Agent\DiscountTiers;
use App\Services\Agent\InstructionCheck;
use App\Services\Agent\Period;
use App\Services\Agent\PeriodResolver;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Computed;

/** Admin memberi instruksi ke agen AI dan melihat pekerjaannya. Agennya sendiri berjalan di antrean. */
class Assistant extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Asisten';

    protected ?string $subheading = 'Minta AI mencari jadwal sepi dan menyiapkan usulan promo. Tidak ada promo yang berlaku sebelum Anda setujui.';

    protected string $view = 'filament.pages.assistant';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    /** Panel hanya memeriksa akses saat halaman dibuka; ini berlaku untuk setiap permintaan sesudahnya. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Instruksi')->columns(2)->schema([
                    Textarea::make('instruction')
                        ->label('Apa yang perlu dikerjakan?')
                        ->placeholder('Contoh: Isi jadwal sepi minggu depan, diskon maksimal 30%.')
                        ->helperText('Dikirim ke layanan AI. Jangan menulis data pelanggan.')
                        ->required()
                        ->trim()
                        ->maxLength(500)
                        ->rule(new NoContactDetails)
                        ->validationMessages([
                            'required' => 'Tulis instruksinya dulu.',
                            'max' => 'Instruksi maksimal 500 karakter.',
                        ])
                        ->rows(3)
                        ->columnSpanFull(),

                    Select::make('period')
                        ->label('Periode jadwal')
                        ->options([
                            PeriodResolver::NEXT_WEEK => 'Minggu depan',
                            PeriodResolver::NEXT_7_DAYS => '7 hari ke depan',
                            PeriodResolver::CUSTOM => 'Rentang khusus',
                        ])
                        ->default(PeriodResolver::NEXT_WEEK)
                        ->selectablePlaceholder(false)
                        ->required()
                        ->live()
                        ->helperText($this->periodHint(...)),

                    TextInput::make('max_discount_percent')
                        ->label('Diskon maksimal')
                        ->helperText('Batas ini tetap berlaku walaupun instruksinya menyebut angka lain.')
                        ->integer()
                        ->required()
                        ->minValue(1)
                        ->maxValue(self::discountLimit())
                        ->default(self::discountLimit())
                        ->validationMessages([
                            '*' => 'Isi dengan bilangan bulat 1 sampai '.self::discountLimit().'.',
                        ])
                        ->suffix('%'),

                    DatePicker::make('date_from')
                        ->label('Dari tanggal')
                        ->required()
                        ->validationMessages(['required' => 'Isi tanggal awalnya.'])
                        ->visible(fn (Get $get) => $get('period') === PeriodResolver::CUSTOM),

                    DatePicker::make('date_to')
                        ->label('Sampai tanggal')
                        ->helperText('Maksimal 14 hari.')
                        ->required()
                        ->validationMessages(['required' => 'Isi tanggal akhirnya.'])
                        ->visible(fn (Get $get) => $get('period') === PeriodResolver::CUSTOM),
                ]),
            ]);
    }

    public function start(): void
    {
        if (! config('agent.enabled')) {
            $this->warn('Asisten sedang dimatikan', 'Hubungi pengelola server untuk menyalakannya.');

            return;
        }

        if ($this->latestRun?->isActive()) {
            $this->warn('Asisten masih bekerja', 'Tunggu sampai instruksi sebelumnya selesai.');

            return;
        }

        $data = $this->form->getState();

        try {
            // Diperiksa di sini, karena di dalam run LLM hanya melihat kesalahan umum
            DiscountTiers::fromConfig();
        } catch (InvalidArgumentException $e) {
            $this->warn('Pengaturan agen salah', $e->getMessage());

            return;
        }

        $period = $this->period($data);
        $run = AgentRun::create([
            'user_id' => auth()->id(),
            'instruction' => $data['instruction'],
            'date_from' => $period->from->toDateString(),
            'date_to' => $period->to->toDateString(),
            'max_discount_percent' => $data['max_discount_percent'],
        ]);
        RunAgent::dispatch($run);
        unset($this->latestRun);
    }

    /** Run terakhir milik admin ini, jadi hasilnya tetap ada setelah halaman dimuat ulang. */
    #[Computed]
    public function latestRun(): ?AgentRun
    {
        return AgentRun::with('steps')->where('user_id', auth()->id())->latest('id')->first();
    }

    /** @return array{label: string, color: string} */
    public function runStatus(AgentRun $run): array
    {
        if ($run->wasDeclined()) {
            return ['label' => 'Tidak dikerjakan', 'color' => 'warning'];
        }

        return match ($run->status) {
            AgentRun::QUEUED => ['label' => 'Menunggu giliran', 'color' => 'gray'],
            AgentRun::RUNNING => ['label' => 'Sedang bekerja', 'color' => 'info'],
            AgentRun::COMPLETED => ['label' => 'Selesai', 'color' => 'success'],
            default => ['label' => 'Gagal', 'color' => 'danger'],
        };
    }

    public function failureMessage(AgentRun $run): string
    {
        return match ($run->error_code) {
            'llm_unavailable' => 'Layanan AI tidak bisa dihubungi atau terlalu lama menjawab. Coba lagi beberapa saat lagi.',
            'llm_invalid_response' => 'Jawaban AI tidak bisa dibaca. Coba lagi, atau tulis instruksinya dengan lebih sederhana.',
            'loop_detected' => 'AI mengulang langkah yang sama berulang kali, jadi pekerjaannya dihentikan. Coba lagi dengan instruksi yang lebih jelas.',
            'limit_reached' => 'Batas waktu atau batas langkah habis sebelum pekerjaannya selesai. Coba periode yang lebih pendek.',
            'worker_timeout' => 'Pekerjaan terhenti di server sebelum selesai. Coba lagi.',
            default => 'Terjadi kesalahan di server. Rinciannya ada di log.',
        };
    }

    /** @return array{label: string, color: string} */
    public function stepStatus(AgentStep $step): array
    {
        return match ($step->status) {
            AgentStep::OK => ['label' => 'Berhasil', 'color' => 'success'],
            AgentStep::REJECTED => ['label' => 'Ditolak', 'color' => 'warning'],
            default => ['label' => 'Gagal', 'color' => 'danger'],
        };
    }

    public function stepLabel(AgentStep $step): string
    {
        return match ($step->tool) {
            'set_plan' => 'Menyusun rencana',
            'get_showtime_occupancy' => 'Membaca jadwal sepi',
            'get_active_promos' => 'Memeriksa promo yang sudah ada',
            'get_top_snacks' => 'Membaca snack terlaris',
            'propose_promo' => 'Mengusulkan promo',
            InstructionCheck::Scope->value, InstructionCheck::Mode->value => 'Memeriksa instruksi',
            // AI bisa meminta tool apa saja; nama yang tidak dikenal selalu ditolak
            default => "Meminta {$step->tool}",
        };
    }

    /** Isi singkat hasil langkah; null bila tidak ada yang bisa ditampilkan. */
    public function stepDetail(AgentStep $step): ?string
    {
        $result = $step->result ?? [];

        if ($step->status !== AgentStep::OK) {
            return $result['error'] ?? null;
        }

        return match (true) {
            isset($result['out_of_scope']) => 'Di luar tugas asisten',
            isset($result['view_only']) => 'Hanya melihat, tanpa usulan',
            isset($result['saved_steps']) => "{$result['saved_steps']} langkah",
            isset($result['needs_promo'], $result['showtimes_in_period']) => "{$result['needs_promo']} dari {$result['showtimes_in_period']} jadwal perlu promo"
                .(empty($result['already_targeted']) ? '' : ", {$result['already_targeted']} sudah punya promo atau usulan"),
            isset($result['promo_count']) => "{$result['promo_count']} promo aktif atau akan datang",
            isset($result['snacks']) => count($result['snacks']).' produk',
            isset($result['group'], $result['discount_percent'], $result['showtime_count']) => "Kelompok {$result['group']}: diskon {$result['discount_percent']}% untuk {$result['showtime_count']} jadwal",
            default => null,
        };
    }

    private static function discountLimit(): int
    {
        return min(config('agent.max_discount_percent'), DiscountTiers::MAX_DISCOUNT_PERCENT);
    }

    /** Tanggal pasti dari pilihan periode, supaya admin melihat tanggal yang sama dengan agen. */
    private function periodHint(Get $get): ?string
    {
        $choice = $get('period');

        if (! in_array($choice, [PeriodResolver::NEXT_WEEK, PeriodResolver::NEXT_7_DAYS], true)) {
            return null;
        }

        $period = app(PeriodResolver::class)->resolve($choice);
        $format = fn (CarbonInterface $date) => $date->locale('id')->isoFormat('ddd, D MMM YYYY');

        return "{$format($period->from)} sampai {$format($period->to)}";
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function period(array $data): Period
    {
        try {
            return app(PeriodResolver::class)->resolve($data['period'], $data['date_from'] ?? null, $data['date_to'] ?? null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.date_to' => $e->getMessage()]);
        }
    }

    private function warn(string $title, string $body): void
    {
        Notification::make()->warning()->title($title)->body($body)->send();
    }
}
