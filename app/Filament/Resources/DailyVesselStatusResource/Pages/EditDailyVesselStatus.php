<?php

namespace App\Filament\Resources\DailyVesselStatusResource\Pages;

use App\Filament\Resources\DailyVesselStatusResource;
use App\Models\DailyVesselStatus;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditDailyVesselStatus extends EditRecord
{
    protected static string $resource = DailyVesselStatusResource::class;

    protected static ?string $title = 'تعديل الموقف اليومي للسفن';

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('حذف الموقف'),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! empty($data['record_date'])) {
            DailyVesselStatus::onlyTrashed()
                ->whereDate('record_date', $data['record_date'])
                ->where('id', '!=', $record->getKey())
                ->forceDelete();
        }

        $record->update($data);

        return $record;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
