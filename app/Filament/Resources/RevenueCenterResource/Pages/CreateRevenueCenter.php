<?php

namespace App\Filament\Resources\RevenueCenterResource\Pages;

use App\Filament\Resources\RevenueCenterResource;
use App\Models\RevenueCenter;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRevenueCenter extends CreateRecord
{
    protected static string $resource = RevenueCenterResource::class;

    protected ?string $heading = 'إضافة مركز إيراد';

    protected function handleRecordCreation(array $data): Model
    {
        $existing = RevenueCenter::withTrashed()
            ->where('code', $data['code'])
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $existing->update($data);

            return $existing;
        }

        return RevenueCenter::create($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
