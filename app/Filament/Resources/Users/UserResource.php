<?php

namespace App\Filament\Resources\Users;

use App\Filament\Concerns\TrashActions;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use App\Services\UserDeactivator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use STS\FilamentImpersonate\Actions\Impersonate;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $modelLabel = 'User';

    protected static ?string $pluralModelLabel = 'User';

    protected static string|\UnitEnum|null $navigationGroup = 'Pengguna & Akses';

    protected static ?int $navigationSort = 1;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return TrashActions::routeBindingQuery(parent::getRecordRouteBindingEloquentQuery());
    }

    /**
     * Aksi Nonaktifkan yang sama untuk daftar dan halaman ubah user. Semua tugas user wajib dialihkan ke pengganti
     * yang dipilih; bila belum ada kandidat yang sah, aksi ditolak sebelum modal dibuka.
     */
    /** "Masuk sebagai": siapa yang boleh dan ke akun mana ditentukan User::canImpersonate() dan User::canBeImpersonated(). */
    public static function impersonateAction(): Impersonate
    {
        return Impersonate::make()
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => __('filament-impersonate::action.modal_heading', ['name' => filament()->getUserName($record)]))
            ->modalDescription(__('filament-impersonate::action.modal_description'))
            ->modalSubmitActionLabel(__('filament-impersonate::action.modal_submit'))
            ->redirectTo(fn (): string => filament()->getUrl())
            ->backTo(fn (): string => static::getUrl('index'));
    }

    public static function deactivateAction(): Action
    {
        return Action::make('deactivate')->label('Nonaktifkan')->icon(Heroicon::OutlinedNoSymbol)->color('warning')
            ->visible(fn (User $record): bool => app(UserDeactivator::class)->deactivationDenialReason(auth()->user(), $record) === null)
            ->modalHeading(fn (User $record): string => "Nonaktifkan {$record->name}?")
            ->modalDescription(fn (User $record): HtmlString => static::workloadSummary($record))
            ->modalSubmitActionLabel('Ya, nonaktifkan')
            ->schema(fn (User $record): array => static::replacementFields($record))
            ->mountUsing(function (Action $action, User $record, ?Schema $schema): void {
                $message = app(UserDeactivator::class)->missingCandidatesMessage($record);
                if ($message !== null) {
                    Notification::make()->danger()->title('User belum bisa dinonaktifkan')->body($message)->persistent()->send();
                    $action->cancel();
                }
                $schema?->fill();
            })
            ->action(function (Action $action, User $record, array $data): void {
                try {
                    app(UserDeactivator::class)->deactivate($record, auth()->user(), $data);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('User belum bisa dinonaktifkan')->body(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();
                }
                Notification::make()->success()->title('User dinonaktifkan')->body('Tugasnya sudah dialihkan dan user langsung keluar dari aplikasi.')->send();
            });
    }

    /** Aksi Aktifkan kembali: user bisa masuk lagi dengan peran dan izin semula. */
    public static function reactivateAction(): Action
    {
        return Action::make('reactivate')->label('Aktifkan kembali')->icon(Heroicon::OutlinedArrowPath)->color('success')
            ->visible(fn (User $record): bool => app(UserDeactivator::class)->reactivationDenialReason(auth()->user(), $record) === null)
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Aktifkan kembali {$record->name}?")
            ->modalDescription('User bisa masuk lagi dengan peran dan izin semula. Tugas yang sudah dialihkan tidak dikembalikan otomatis.')
            ->modalSubmitActionLabel('Ya, aktifkan')
            ->action(function (Action $action, User $record): void {
                try {
                    app(UserDeactivator::class)->reactivate($record, auth()->user());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('User belum bisa diaktifkan kembali')->body(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();
                }
                Notification::make()->success()->title('User diaktifkan kembali')->send();
            });
    }

    /**
     * Ringkasan tugas user yang dihitung dari database, untuk deskripsi modal Nonaktifkan dan Hapus.
     * Di modal Hapus (`$forDeletion`) peran dan izin disebut tersimpan untuk pemulihan, bukan untuk diaktifkan kembali.
     */
    public static function workloadSummary(User $record, bool $forDeletion = false): HtmlString
    {
        $workload = app(UserDeactivator::class)->workload($record);
        $lines = array_filter([
            $workload['documents'] > 0 ? "{$workload['documents']} dokumen sebagai PIC (termasuk dokumen yang dihapus)" : null,
            $workload['requests'] > 0 ? "{$workload['requests']} pengajuan berjalan sebagai PIC atau pemeriksa" : null,
            $workload['document_types'] > 0 ? "{$workload['document_types']} jenis dokumen sebagai PIC atau pemeriksa pengajuan" : null,
        ]);
        $summary = $lines === []
            ? '<p>User ini tidak memegang tugas apa pun.</p>'
            : '<p>Tugas yang akan dialihkan ke pengganti:</p><ul style="list-style: disc; padding-left: 1.25rem">'
                .implode('', array_map(fn (string $line): string => "<li>{$line}</li>", $lines)).'</ul>';
        if ($workload['drafts'] > 0) {
            $summary .= "<p>{$workload['drafts']} draf pengajuan milik user ini dibiarkan apa adanya.</p>";
        }

        $kept = $forDeletion ? 'Peran dan izinnya tetap disimpan bila user dipulihkan.' : 'Peran dan izinnya tetap disimpan agar bisa diaktifkan kembali.';

        return new HtmlString($summary."<p>User langsung keluar dari aplikasi. {$kept}</p>");
    }

    /**
     * Satu Select wajib per kelompok tugas yang jumlahnya lebih dari nol; opsinya hanya kandidat yang sah.
     * Dipakai modal Nonaktifkan dan modal Hapus; nama field sama dengan kunci kelompok UserDeactivator.
     *
     * @return list<Select>
     */
    public static function replacementFields(User $record): array
    {
        $deactivator = app(UserDeactivator::class);
        $fields = [
            UserDeactivator::GROUP_DOCUMENT_PIC => fn (): Select => Select::make(UserDeactivator::GROUP_DOCUMENT_PIC)->label('Pengganti PIC dokumen'),
            UserDeactivator::GROUP_REVIEWER => fn (): Select => Select::make(UserDeactivator::GROUP_REVIEWER)->label('Pengganti pemeriksa / PIC pengajuan')
                ->helperText('Hanya user dengan izin "Periksa pengajuan". PIC pengajuan pada jenis dokumen juga harus punya nomor WhatsApp valid.'),
        ];

        return array_map(fn (string $group): Select => $fields[$group]()
            ->options(fn (): array => $deactivator->candidateOptions($record, $group))->searchable()->required(), $deactivator->requiredGroups($record));
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
