<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\StoreAddressRequest;
use App\Http\Requests\Account\UpdateAddressRequest;
use App\Http\Resources\AddressResource;
use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AddressController extends Controller
{
    /** Listar endereços do cliente. */
    public function index(Request $request): JsonResponse
    {
        $addresses = $request->user()->customer->addresses()->orderByDesc('is_default')->orderBy('created_at')->get();

        return response()->json(['data' => AddressResource::collection($addresses)]);
    }

    /** Cadastrar novo endereço. */
    public function store(StoreAddressRequest $request): JsonResponse
    {
        $data = $request->validated();
        $customer = $request->user()->customer;

        $address = DB::transaction(function () use ($data, $customer) {
            $isFirst = $customer->addresses()->count() === 0;
            $isDefault = ($data['isDefault'] ?? false) || $isFirst;

            if ($isDefault) {
                $customer->addresses()->update(['is_default' => false]);
            }

            return $customer->addresses()->create([
                'label' => $data['label'],
                'recipient' => $data['recipient'],
                'zip_code' => $data['zipCode'],
                'street' => $data['street'],
                'number' => $data['number'],
                'complement' => $data['complement'] ?? null,
                'district' => $data['district'],
                'city' => $data['city'],
                'state' => $data['state'],
                'is_default' => $isDefault,
            ]);
        });

        return response()->json(['data' => new AddressResource($address)], 201);
    }

    /** Atualizar endereço. */
    public function update(UpdateAddressRequest $request, string $id): JsonResponse
    {
        $address = $this->findOwnAddress($request, $id);
        $data = $request->validated();

        DB::transaction(function () use ($data, $address, $request) {
            $isDefault = $data['isDefault'] ?? $address->is_default;

            if ($isDefault && ! $address->is_default) {
                $request->user()->customer->addresses()->update(['is_default' => false]);
            }

            $address->update([
                'label' => $data['label'],
                'recipient' => $data['recipient'],
                'zip_code' => $data['zipCode'],
                'street' => $data['street'],
                'number' => $data['number'],
                'complement' => $data['complement'] ?? null,
                'district' => $data['district'],
                'city' => $data['city'],
                'state' => $data['state'],
                'is_default' => $isDefault,
            ]);
        });

        return response()->json(['data' => new AddressResource($address->fresh())]);
    }

    /** Definir endereço padrão. */
    public function setDefault(Request $request, string $id): JsonResponse
    {
        $address = $this->findOwnAddress($request, $id);

        DB::transaction(function () use ($address, $request) {
            $request->user()->customer->addresses()->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return response()->json(['data' => new AddressResource($address->fresh())]);
    }

    /** Remover endereço. */
    public function destroy(Request $request, string $id): Response
    {
        $address = $this->findOwnAddress($request, $id);
        $address->delete();

        return response()->noContent();
    }

    private function findOwnAddress(Request $request, string $id): Address
    {
        $address = $request->user()->customer->addresses()->find($id);

        if (! $address) {
            throw DomainException::notFound('Endereço não encontrado.');
        }

        return $address;
    }
}
