<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\DescribesAgentRuns;
use App\Filament\Resources\AgentRuns\AgentRunResource;
use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Product;
use App\Models\User;
use App\Rules\NoContactDetails;
use App\Services\Agent\DiscountTiers;
use App\Services\Agent\OccupancyReport;
use App\Services\Agent\OccupancyService;
use App\Services\Agent\Period;
use App\Services\Agent\PeriodResolver;
use App\Services\Agent\PromoName;
use App\Services\Agent\PromoResult;
use App\Services\Agent\PromoResults;
use App\Services\Agent\ProposalEdit;
use App\Services\Agent\ProposalEditRefused;
use App\Services\Agent\ProposalExecutor;
use App\Services\Agent\RunRefused;
use App\Services\Agent\RunStarter;
use App\Services\Agent\ShowtimeOccupancy;
use App\Services\DemoSales;
use BackedEnum;
use Carbon\CarbonInterface;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Throwable;

/** Admin memberi instruksi ke agen AI, melihat pekerjaannya, lalu memutuskan usulannya. Agennya sendiri berjalan di antrean. */
class Assistant extends Page
{
    use DescribesAgentRuns;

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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('history')
                ->label('Riwayat')
                ->icon('heroicon-o-clock')
                ->color('gray')
                ->url(AgentRunResource::getUrl()),
        ];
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
                        ->helperText('Boleh dibatasi ke film, studio, atau hari tertentu. Dikirim ke layanan AI, jadi jangan menulis data pelanggan.')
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

        $data = $this->form->getState();

        try {
            // Diperiksa di sini, karena di dalam run LLM hanya melihat kesalahan umum
            DiscountTiers::fromConfig();
        } catch (InvalidArgumentException $e) {
            $this->warn('Pengaturan agen salah', $e->getMessage());

            return;
        }

        $period = $this->period($data);

        try {
            app(RunStarter::class)->start(auth()->user(), [
                'instruction' => $data['instruction'],
                'date_from' => $period->from->toDateString(),
                'date_to' => $period->to->toDateString(),
                'max_discount_percent' => $data['max_discount_percent'],
            ]);
        } catch (RunRefused $e) {
            $this->warn($e->title, $e->getMessage());
        }

        unset($this->latestRun);
    }

    /** Run terakhir milik admin ini, jadi hasilnya tetap ada setelah halaman dimuat ulang. */
    #[Computed]
    public function latestRun(): ?AgentRun
    {
        $run = AgentRun::with('steps')->where('user_id', auth()->id())->latest('id')->first();

        if ($run?->isActive()) {
            $run->failIfStuck();
        }

        return $run;
    }

    /**
     * Jadwal sepi di periode run terakhir menurut keadaan sekarang, dihitung server tanpa AI.
     *
     * Null bila tidak bisa dihitung, supaya kartu usulan di halaman yang sama tetap bisa dipakai.
     */
    #[Computed]
    public function currentReport(): ?OccupancyReport
    {
        try {
            return app(OccupancyService::class)->reportForRun($this->latestRun);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return Collection<string, Collection<int, ShowtimeOccupancy>>|null Jadwal yang dilewatkan AI dan sekarang masih perlu promo */
    public function missedGroups(AgentRun $run): ?Collection
    {
        return $this->currentReport?->only($run->coverage['missed'])->groups();
    }

    /** @return Collection<int, AgentProposal> Dari semua run dan semua admin, supaya tidak ada yang menahan jadwal tanpa terlihat */
    #[Computed]
    public function pendingProposals(): Collection
    {
        return AgentProposal::awaitingDecision()->latest('agent_run_id')->orderBy('id')->get()->toBase();
    }

    /** @return Collection<int, AgentProposal> */
    #[Computed]
    public function decidedProposals(): Collection
    {
        // Relasi result sengaja tidak dimuat, karena model Promo menulis is_active setiap kali dibaca
        return AgentProposal::with('decidedBy')
            ->where(fn ($query) => $query->where('status', '!=', AgentProposal::PENDING)->orWhere('expires_at', '<=', now()))
            ->orderByRaw('coalesce(decided_at, expires_at) desc')->latest('id')
            ->limit(5)->get()->toBase();
    }

    /** @return Collection<int, PromoResult>|null null bila tidak bisa dihitung */
    #[Computed]
    public function promoResults(): ?Collection
    {
        try {
            return app(PromoResults::class)->latest();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Penjualan di basis data demo fiktif, jadi hasilnya wajib ditandai simulasi. */
    #[Computed]
    public function isSimulated(): bool
    {
        return app(DemoSales::class)->isDemoDatabase();
    }

    public function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Setujui')
            ->icon('heroicon-o-check')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Setujui usulan ini?')
            ->modalDescription(function (array $arguments) {
                $payload = $this->proposal($arguments)->payload;

                return "\"{$payload['name']}\" langsung berlaku untuk penonton di ".count($payload['showtime_ids'])." jadwal, dengan diskon {$payload['discount_value']}%.";
            })
            ->modalSubmitActionLabel('Ya, buat promonya')
            ->modalCancelActionLabel('Batal')
            ->action(function (array $arguments) {
                $proposal = $this->proposal($arguments);
                $this->decide(AgentProposal::EXECUTED, fn (ProposalExecutor $executor, User $admin) => $executor->approve($proposal, $admin));
            });
    }

    /** Ubah dan setujui dalam satu langkah, jadi yang disetujui selalu isi yang sedang dilihat admin di formulir. */
    public function editAction(): Action
    {
        return Action::make('edit')
            ->label('Ubah')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->modalHeading('Ubah lalu setujui')
            ->modalDescription('Diskon, kuota, dan jadwal hanya bisa dikurangi. Usulan asli dari AI tetap tersimpan di riwayat.')
            ->modalSubmitActionLabel('Setujui dengan isi ini')
            ->modalCancelActionLabel('Batal')
            ->fillForm(fn (array $arguments) => $this->proposal($arguments)->payload)
            ->schema(function (array $arguments) {
                $proposal = $this->proposal($arguments);

                // Isiannya diperiksa ProposalEdit, supaya aturannya hanya ada di satu tempat
                return [
                    TextInput::make('name')
                        ->label('Nama promo')
                        ->helperText('Dibaca penonton. Bila menyebut persen, samakan dengan diskonnya.')
                        ->markAsRequired(),

                    TextInput::make('discount_value')
                        ->label('Diskon')
                        ->type('number')
                        ->helperText('1 sampai '.ProposalEdit::discountLimit($proposal).'%.')
                        ->markAsRequired()
                        ->live(debounce: 500)
                        ->suffix('%'),

                    TextInput::make('quota')
                        ->label('Kuota')
                        ->type('number')
                        ->helperText(fn (Get $get) => 'Maksimal '.ProposalEdit::quotaLimit($proposal, $get('showtime_ids') ?? []).' transaksi untuk jadwal yang dipilih.')
                        ->markAsRequired()
                        ->suffix('transaksi'),

                    CheckboxList::make('showtime_ids')
                        ->label('Jadwal')
                        ->options(collect($proposal->evidence['showtimes'])->mapWithKeys(fn (array $show) => [$show['id'] => "{$show['movie']}, {$show['studio']}"]))
                        ->descriptions(collect($proposal->evidence['showtimes'])->mapWithKeys(fn (array $show) => [
                            $show['id'] => $this->dateTime($show['starts_at']).", rata-rata terisi {$this->decimal($show['baseline'])}%",
                        ]))
                        ->columns(['md' => 2])
                        ->bulkToggleable()
                        ->selectAllAction(fn (Action $action) => $action->label('Pilih semua'))
                        ->deselectAllAction(fn (Action $action) => $action->label('Lepas semua'))
                        ->markAsRequired()
                        ->live(),

                    Text::make(fn (Get $get) => $this->editPreview($proposal, $get('showtime_ids') ?? [], $get('discount_value'))),
                ];
            })
            ->action(function (array $arguments, array $data) {
                $proposal = $this->proposal($arguments);

                try {
                    $this->decide(AgentProposal::EXECUTED, fn (ProposalExecutor $executor, User $admin) => $executor->approve($proposal, $admin, $data));
                } catch (ProposalEditRefused $e) {
                    if ($e->errors !== []) {
                        // Layar digulir ke isian yang salah, karena daftar jadwalnya bisa panjang
                        $this->dispatch('form-validation-error', livewireId: $this->getId());
                        $path = 'mountedActions.'.array_key_last($this->mountedActions).'.data.';

                        throw ValidationException::withMessages(collect($e->errors)->mapWithKeys(fn (string $message, string $field) => [$path.$field => $message])->all());
                    }

                    $this->warn('Usulan sudah diputuskan lebih dulu', "Perubahan Anda tidak dipakai. Statusnya: {$this->proposalStatus($proposal->fresh())['label']}.");
                }
            });
    }

    public function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Tolak')
            ->icon('heroicon-o-x-mark')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Tolak usulan ini?')
            ->modalDescription('Promonya tidak dibuat, dan jadwalnya bisa diusulkan lagi.')
            ->modalSubmitActionLabel('Tolak usulan')
            ->modalCancelActionLabel('Batal')
            ->schema([
                Textarea::make('note')
                    ->label('Catatan (boleh kosong)')
                    ->trim()
                    ->maxLength(500)
                    ->validationMessages(['max' => 'Catatan maksimal 500 karakter.'])
                    ->rows(2),
            ])
            ->action(function (array $arguments, array $data) {
                $proposal = $this->proposal($arguments);
                $this->decide(AgentProposal::REJECTED, fn (ProposalExecutor $executor, User $admin) => $executor->reject($proposal, $admin, $data['note'] ?? null));
            });
    }

    public function nameWarning(AgentProposal $proposal): ?string
    {
        return PromoName::problem($proposal->payload['name'], collect($proposal->evidence['showtimes']), products: once(fn () => Product::pluck('name')->all()));
    }

    /** Yang dihitung server dari isian formulir Ubah. */
    private function editPreview(AgentProposal $proposal, array $showtimeIds, mixed $discount): string
    {
        $shows = collect($proposal->evidence['showtimes'])->whereIn('id', $showtimeIds);

        if ($shows->isEmpty() || ! is_numeric($discount)) {
            return 'Pilih jadwal dan isi diskonnya untuk melihat batas potongannya.';
        }

        $maxDiscount = number_format(ProposalEdit::maxDiscount($proposal, $showtimeIds, (int) $discount), 0, ',', '.');

        return "Potongan maksimal Rp{$maxDiscount} per transaksi. Promo berakhir {$this->dateTime($shows->max('starts_at'))}.";
    }

    /** @param array<string, mixed> $arguments Dari browser, jadi hanya ID-nya yang dipakai */
    private function proposal(array $arguments): AgentProposal
    {
        return AgentProposal::findOrFail($arguments['proposal'] ?? null);
    }

    /** @param Closure(ProposalExecutor, User): AgentProposal $decision */
    private function decide(string $expected, Closure $decision): void
    {
        try {
            $proposal = $decision(app(ProposalExecutor::class), auth()->user());
        } catch (AuthorizationException|ProposalEditRefused $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->title('Terjadi kesalahan di server')->body('Keputusan belum tersimpan dan usulannya masih menunggu. Coba lagi.')->send();

            return;
        } finally {
            unset($this->pendingProposals, $this->decidedProposals, $this->promoResults);
        }

        $mine = $proposal->decided_by === auth()->id();

        match (true) {
            $mine && $proposal->status === $expected => Notification::make()->success()
                ->title($expected === AgentProposal::EXECUTED ? 'Promo sudah dibuat' : 'Usulan ditolak')
                ->body($expected === AgentProposal::EXECUTED ? 'Sudah berlaku untuk penonton. Promonya bisa dilihat di menu Promos.' : 'Tidak ada promo yang dibuat.')
                ->send(),
            $mine && $expected === AgentProposal::EXECUTED && $proposal->failure_reason !== null => Notification::make()->danger()
                ->title('Promo tidak dibuat')->body($proposal->failure_reason)->persistent()->send(),
            default => $this->warn('Usulan sudah diputuskan lebih dulu', "Statusnya: {$this->proposalStatus($proposal)['label']}."),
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
