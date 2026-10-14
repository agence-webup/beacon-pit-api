<?php

namespace App\Filament\Resources\Compositions;

use App\Filament\Pages\CompositionEditor;
use App\Filament\Resources\Compositions\Pages\ListCompositions;
use App\Filament\Resources\Compositions\Pages\ViewComposition;
use App\Models\Composition;
use App\Support\Composition\CompositionRenderer;
use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\HasSentenceCaseLabels;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Browse and look at the compositions drawn in {@see CompositionEditor}. Every user sees all of them for now.
 */
class CompositionResource extends Resource
{
    use HasSentenceCaseLabels;

    protected static ?string $model = Composition::class;

    protected static ?string $modelLabel = 'composition';

    protected static ?string $pluralModelLabel = 'compositions';

    protected static ?string $navigationLabel = 'Compositions';

    protected static string|UnitEnum|null $navigationGroup = BeaconPitNavigationGroup::Diffusion;

    protected static ?int $navigationSort = 35;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * The editor belongs to this menu entry: it stays selected while a composition is edited.
     *
     * @return list<string>
     */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [
            static::getRouteBaseName().'.*',
            CompositionEditor::getRouteName(),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(mixed $record): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informations')
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label('Nom'),
                    TextEntry::make('user.name')->label('Créée par')->placeholder('—'),
                    TextEntry::make('size')
                        ->label('Dessinée pour')
                        ->state(fn (Composition $record): string => "{$record->ref_width} × {$record->ref_height}"),
                    TextEntry::make('widget_count')
                        ->label('Éléments')
                        ->state(fn (Composition $record): int => count($record->widgets)),
                    TextEntry::make('updated_at')->label('Modifiée le')->dateTime('d/m/Y H:i'),
                ]),
            Section::make('Aperçu')
                ->schema([
                    ViewEntry::make('preview')
                        ->hiddenLabel()
                        ->view('filament.contents.module-preview', fn (Composition $record): array => [
                            'svg' => app(CompositionRenderer::class)->render($record->widgets, $record->ref_width, $record->ref_height)->toSvg(),
                            'caption' => "Aperçu à la taille d’origine, {$record->ref_width} × {$record->ref_height}.",
                            'width' => $record->ref_width,
                            'height' => $record->ref_height,
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nom')->searchable()->sortable(),
                TextColumn::make('user.name')->visibleFrom('sm')->label('Créée par')->placeholder('—')->sortable(),
                TextColumn::make('size')->visibleFrom('sm')
                    ->label('Taille')
                    ->state(fn (Composition $record): string => "{$record->ref_width} × {$record->ref_height}"),
                TextColumn::make('widget_count')->visibleFrom('sm')
                    ->label('Éléments')
                    ->state(fn (Composition $record): int => count($record->widgets)),
                TextColumn::make('updated_at')->visibleFrom('sm')->label('Modifiée le')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordUrl(fn (Composition $record): string => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('open')
                    ->label('Modifier')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Ouvrir dans l’éditeur')
                    ->visible(fn (Composition $record): bool => $record->user_id === auth()->id())
                    ->url(fn (Composition $record): string => CompositionEditor::getUrl(['composition' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompositions::route('/'),
            'view' => ViewComposition::route('/{record}'),
        ];
    }
}
