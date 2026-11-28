<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerAddressService
{
    public function createAddress(User $user, array $data): CustomerAddress
    {
        $this->assertCustomer($user);

        return DB::transaction(function () use ($user, $data) {
            // Serialize all default-address mutations per customer using parent User row lock
            User::where('id', $user->id)->lockForUpdate()->firstOrFail();

            $existingAddresses = CustomerAddress::where('user_id', $user->id)
                ->lockForUpdate()
                ->get();

            $makeDefault = $existingAddresses->isEmpty() || !empty($data['is_default']);

            if ($makeDefault && $existingAddresses->isNotEmpty()) {
                CustomerAddress::where('user_id', $user->id)->update(['is_default' => false]);
            }

            $address = CustomerAddress::create([
                'user_id' => $user->id,
                'label' => trim((string) $data['label']),
                'full_address' => trim((string) $data['full_address']),
                'delivery_phone' => trim((string) $data['delivery_phone']),
                'city' => isset($data['city']) && trim((string) $data['city']) !== '' ? trim((string) $data['city']) : null,
                'state' => isset($data['state']) && trim((string) $data['state']) !== '' ? trim((string) $data['state']) : 'Kaduna State',
                'is_default' => $makeDefault,
            ]);

            AuditLog::record(
                'customer.address_created',
                $address,
                null,
                [
                    'label' => $address->label,
                    'is_default' => $address->is_default,
                ],
                $user->id
            );

            return $address;
        });
    }

    public function updateAddress(User $user, CustomerAddress $address, array $data): CustomerAddress
    {
        $this->assertOwnership($user, $address);

        return DB::transaction(function () use ($user, $address, $data) {
            User::where('id', $user->id)->lockForUpdate()->firstOrFail();

            $lockedAddress = CustomerAddress::where('id', $address->id)
                ->lockForUpdate()
                ->firstOrFail();

            $otherCount = CustomerAddress::where('user_id', $user->id)
                ->where('id', '!=', $lockedAddress->id)
                ->lockForUpdate()
                ->count();

            $wantsDefault = array_key_exists('is_default', $data)
                ? (bool) $data['is_default']
                : $lockedAddress->is_default;

            if ($lockedAddress->is_default && !$wantsDefault && $otherCount > 0) {
                throw ValidationException::withMessages([
                    'is_default' => ['Choose another saved address as default before unsetting your primary default address.'],
                ]);
            }

            if ($otherCount === 0) {
                $wantsDefault = true;
            }

            if ($wantsDefault && !$lockedAddress->is_default) {
                CustomerAddress::where('user_id', $user->id)
                    ->where('id', '!=', $lockedAddress->id)
                    ->update(['is_default' => false]);
            }

            $lockedAddress->label = trim((string) $data['label']);
            $lockedAddress->full_address = trim((string) $data['full_address']);
            $lockedAddress->delivery_phone = trim((string) $data['delivery_phone']);
            $lockedAddress->city = isset($data['city']) && trim((string) $data['city']) !== '' ? trim((string) $data['city']) : null;
            $lockedAddress->state = isset($data['state']) && trim((string) $data['state']) !== '' ? trim((string) $data['state']) : 'Kaduna State';
            $lockedAddress->is_default = $wantsDefault;
            $lockedAddress->save();

            AuditLog::record(
                'customer.address_updated',
                $lockedAddress,
                null,
                [
                    'label' => $lockedAddress->label,
                    'is_default' => $lockedAddress->is_default,
                ],
                $user->id
            );

            return $lockedAddress;
        });
    }

    public function setDefault(User $user, CustomerAddress $address): CustomerAddress
    {
        $this->assertOwnership($user, $address);

        return DB::transaction(function () use ($user, $address) {
            User::where('id', $user->id)->lockForUpdate()->firstOrFail();

            CustomerAddress::where('user_id', $user->id)->lockForUpdate()->get();

            CustomerAddress::where('user_id', $user->id)
                ->where('id', '!=', $address->id)
                ->update(['is_default' => false]);

            $lockedAddress = CustomerAddress::where('id', $address->id)->firstOrFail();
            $lockedAddress->is_default = true;
            $lockedAddress->save();

            AuditLog::record(
                'customer.address_default_changed',
                $lockedAddress,
                null,
                ['label' => $lockedAddress->label],
                $user->id
            );

            return $lockedAddress;
        });
    }

    public function deleteAddress(User $user, CustomerAddress $address): void
    {
        $this->assertOwnership($user, $address);

        DB::transaction(function () use ($user, $address) {
            User::where('id', $user->id)->lockForUpdate()->firstOrFail();

            $lockedAddress = CustomerAddress::where('id', $address->id)
                ->lockForUpdate()
                ->firstOrFail();

            $otherCount = CustomerAddress::where('user_id', $user->id)
                ->where('id', '!=', $lockedAddress->id)
                ->lockForUpdate()
                ->count();

            if ($lockedAddress->is_default && $otherCount > 0) {
                throw ValidationException::withMessages([
                    'address' => ['Choose another address as your default before deleting your current default delivery address.'],
                ]);
            }

            $snapshot = [
                'address_id' => $lockedAddress->id,
                'label' => $lockedAddress->label,
            ];

            $lockedAddress->delete();

            AuditLog::record(
                'customer.address_deleted',
                $user,
                $snapshot,
                null,
                $user->id
            );
        });
    }

    protected function assertCustomer(User $user): void
    {
        if (!$user->isCustomer() || !$user->is_active) {
            throw new AuthorizationException('Forbidden. Customer account access required.');
        }
    }

    protected function assertOwnership(User $user, CustomerAddress $address): void
    {
        $this->assertCustomer($user);

        if ($address->user_id !== $user->id) {
            throw new AuthorizationException('Forbidden. You do not own this saved delivery address.');
        }
    }
}
