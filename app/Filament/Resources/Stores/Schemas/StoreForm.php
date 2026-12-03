<?php

namespace App\Filament\Resources\Stores\Schemas;

use App\Support\MediaStorage;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class StoreForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('user_id')
                    ->relationship('user', 'name')
                    ->required(),
                TextInput::make('name')
                    ->required(),
                TextInput::make('slug')
                    ->required(),
                TextInput::make('city')
                    ->required(),
                TextInput::make('province')
                    ->required()
                    ->default('Jawa Barat'),
                Textarea::make('address')
                    ->required()
                    ->columnSpanFull(),
                TextInput::make('phone')
                    ->tel()
                    ->required(),
                Textarea::make('description')
                    ->columnSpanFull(),
                TextInput::make('logo'),
                TextInput::make('banner'),
                Textarea::make('doa_policy')
                    ->columnSpanFull(),
                TextInput::make('bank_name'),
                TextInput::make('bank_account_number'),
                TextInput::make('bank_account_name'),
                FileUpload::make('qris_image')
                    ->image()
                    ->disk('public')
                    ->directory('stores/qris')
                    ->visibility('public')
                    ->maxSize(2048)
                    ->fetchFileInformation(false)
                    ->saveUploadedFileUsing(static function (TemporaryUploadedFile $file): string {
                        return MediaStorage::store($file, 'stores/qris');
                    })
                    ->getUploadedFileUsing(static function (string $file): ?array {
                        return MediaStorage::filamentUploadedFile($file);
                    }),
                Toggle::make('is_active')
                    ->required(),
            ]);
    }
}
