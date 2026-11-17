<?php

namespace App\Filament\Resources\DailyVesselStatusResource\Pages;

use App\Filament\Resources\DailyVesselStatusResource;
use App\Models\DailyVesselStatus;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDailyVesselStatus extends CreateRecord
{
    protected static string $resource = DailyVesselStatusResource::class;

    protected static ?string $title = 'تسجيل موقف سفن يومي جديد';

    protected function handleRecordCreation(array $data): Model
    {
        $existing = DailyVesselStatus::withTrashed()
            ->whereDate('record_date', $data['record_date'])
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $existing->update($data);

            return $existing;
        }

        return DailyVesselStatus::create($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
