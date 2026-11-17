<?php

namespace App\Filament\Resources\PortResource\Pages;

use App\Filament\Resources\PortResource;
use App\Models\Port;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePort extends CreateRecord
{
    protected static string $resource = PortResource::class;

    protected ?string $heading = 'إضافة ميناء';

    protected function handleRecordCreation(array $data): Model
    {
        $existing = Port::withTrashed()
            ->where('code', $data['code'])
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $existing->update($data);

            return $existing;
        }

        return Port::create($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
