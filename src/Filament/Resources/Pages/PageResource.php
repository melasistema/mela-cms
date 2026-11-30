<?php

namespace Melasistema\MelaCms\Filament\Resources\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Melasistema\MelaCms\Enums\PublicationStatus;
use Melasistema\MelaCms\Filament\Forms\MediaPicker;
use Melasistema\MelaCms\Filament\Forms\RichText;
use Melasistema\MelaCms\Filament\Forms\SeoFields;
use Melasistema\MelaCms\Filament\Forms\SlugInput;
use Melasistema\MelaCms\Filament\Forms\Translations;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\CreatePage;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\EditPage;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\ListPages;
use Melasistema\MelaCms\Labels;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Page;

/**
 * The pages of the site: title, address and text in each language, a
 * template, a cover image and a publication date.
 *
 * A site whose template needs more fields extends this class, adds them to
 * formComponents() under `fields` (a field named `fields.hero.button` is read
 * in the view as $page->field('hero.button')), and sets its class as
 * `resources.pages` in config/mela-cms.php.
 */
class PageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $slug = 'pages';

    protected static ?int $navigationSort = -1;

    public static function getModelLabel(): string
    {
        return static::$modelLabel ?? Labels::get('pages.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return static::$pluralModelLabel ?? Labels::get('pages.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents())->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(static::tableColumns())
            ->defaultSort('updated_at', 'desc')
            ->recordActions([
                static::viewOnSiteAction(),
                EditAction::make(),
                static::deleteAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    static::deleteBulkAction(),
                ]),
            ]);
    }

    /**
     * @return array<Component>
     */
    public static function formComponents(): array
    {
        return [
            Section::make()
                ->columnSpan(['lg' => 2])
                ->schema([
                    Translations::make([
                        TextInput::make('title')
                            ->label(Labels::get('pages.title'))
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(SlugInput::fill()),
                        SlugInput::make('slug')
                            ->label(Labels::get('pages.address'))
                            ->helperText(Labels::get('pages.address_help'))
                            ->prefix('/')
                            ->path()
                            ->required(),
                        RichText::make('body')
                            ->label(Labels::get('pages.text')),
                    ]),
                    SeoFields::make(),
                ]),
            Section::make()
                ->columnSpan(['lg' => 1])
                ->schema([
                    DateTimePicker::make('published_at')
                        ->label(Labels::get('pages.published_at'))
                        ->helperText(Labels::get('pages.published_at_help'))
                        ->seconds(false),
                    Select::make('template')
                        ->label(Labels::get('pages.template'))
                        ->helperText(Labels::get('pages.template_help'))
                        ->options(fn (): array => Page::templates())
                        ->default('default')
                        ->required()
                        ->native(false)
                        // With one template there is nothing to choose.
                        ->visible(fn (): bool => count(Page::templates()) > 1),
                    MediaPicker::make('cover_id')
                        ->label(Labels::get('pages.cover'))
                        ->images(),
                ]),
        ];
    }

    /**
     * @return array<Column>
     */
    public static function tableColumns(): array
    {
        return [
            TextColumn::make('title')
                ->label(Labels::get('pages.title'))
                ->weight('medium')
                ->description(fn (Page $record): string => $record->isHome() ? Labels::get('pages.home') : '/'.$record->path())
                // The title and the address are searched in every site language,
                // lowercased: MySQL compares a JSON value case-sensitively.
                ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(function (Builder $query) use ($search) {
                    $grammar = $query->getQuery()->getGrammar();

                    foreach (app(Languages::class)->all() as $locale) {
                        foreach (["title->{$locale}", "slug->{$locale}"] as $column) {
                            $query->orWhereRaw('lower('.$grammar->wrap($column).') like ?', ['%'.mb_strtolower($search).'%']);
                        }
                    }
                }))
                ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('title->'.app(Languages::class)->default(), $direction)),
            TextColumn::make('template')
                ->label(Labels::get('pages.template'))
                ->formatStateUsing(fn (string $state): string => Page::templates()[$state] ?? $state)
                ->visible(fn (): bool => count(Page::templates()) > 1),
            TextColumn::make('status')
                ->label(Labels::get('pages.status'))
                ->state(fn (Page $record): PublicationStatus => $record->status())
                ->badge(),
            TextColumn::make('updated_at')
                ->label(Labels::get('pages.updated_at'))
                ->since()
                ->sortable(),
        ];
    }

    /**
     * Opens the page on the site. A draft is shown too, to who may edit it.
     */
    public static function viewOnSiteAction(): Action
    {
        return Action::make('viewOnSite')
            ->label(Labels::get('pages.view'))
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->color('gray')
            ->url(fn (Page $record): string => $record->url(), shouldOpenInNewTab: true)
            ->visible(fn (): bool => (bool) config('mela-cms.public_pages'));
    }

    /**
     * Deletes the page, unless it is the home page.
     */
    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->disabled(fn (Page $record): bool => ! $record->isDeletable())
            ->tooltip(fn (Page $record): ?string => $record->isDeletable() ? null : Labels::get('pages.home_kept'));
    }

    /**
     * Deletes the chosen pages and keeps the home page, saying so.
     */
    public static function deleteBulkAction(): DeleteBulkAction
    {
        return DeleteBulkAction::make()
            ->authorizeIndividualRecords(fn (Page $record): Response => $record->isDeletable()
                ? Response::allow()
                : Response::deny(Labels::get('pages.home_kept')));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'create' => CreatePage::route('/create'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }
}
