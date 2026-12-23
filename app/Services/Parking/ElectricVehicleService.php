<?php

namespace App\Services\Parking;

use App\Models\Parking\ElectricVehicle;
use App\Models\Parking\ElectricVehiclePhoto;
use App\Models\User;
use App\Services\Images\PhotoReencoder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * SIV — único caminho de gravação das motos elétricas (14/12/2026).
 *
 * Regras:
 *   - o sócio é conferido no MultiClubes ao gravar: nome e matrícula vêm de
 *     lá, nunca do formulário;
 *   - chassi obrigatório e único entre os cadastros ativos, ou "sem chassi /
 *     ilegível" com o motivo;
 *   - de 1 a 3 fotos, reprocessadas e guardadas no disco privado;
 *   - nada se apaga: quem vendeu recebe baixa, e a baixa pode ser desfeita.
 */
class ElectricVehicleService
{
    private const PHOTO_SIDE = 1600;

    private const THUMB_SIDE = 480;

    public function __construct(
        private ElectricVehicleMemberDirectory $members,
        private PhotoReencoder $reencoder,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data  validado pelo ElectricVehicleRequest
     * @param  list<UploadedFile>  $photos
     */
    public function create(array $data, array $photos, User $user): ElectricVehicle
    {
        $this->assertPhotoCount(count($photos));
        $fields = $this->memberFields((int) $data['member_id']) + $this->vehicleFields($data) + [
            'created_by' => $user->id,
            'created_by_name' => $user->name,
        ];
        $this->assertChassisFree($fields['active_chassis']);

        return $this->persist(new ElectricVehicle($fields), $photos, []);
    }

    /**
     * @param  list<UploadedFile>  $photos  fotos novas
     * @param  list<int>  $removePhotoIds  fotos atuais que saem
     */
    public function update(ElectricVehicle $vehicle, array $data, array $photos, array $removePhotoIds, User $user): ElectricVehicle
    {
        if (! $vehicle->isActive()) {
            $this->fail('member_id', 'Este cadastro está com baixa. Reative antes de editar.');
        }

        $removed = $vehicle->photos->whereIn('id', $removePhotoIds);
        $this->assertPhotoCount($vehicle->photos->count() - $removed->count() + count($photos));

        $fields = $this->vehicleFields($data) + [
            'updated_by' => $user->id,
            'updated_by_name' => $user->name,
        ];

        // Só volta ao MultiClubes se o dono mudou: corrigir a cor não pode
        // depender dele, nem de o sócio continuar ativo.
        if ((int) $data['member_id'] !== $vehicle->member_id) {
            $fields += $this->memberFields((int) $data['member_id']);
        }
        $this->assertChassisFree($fields['active_chassis'], $vehicle->id);

        return $this->persist($vehicle->fill($fields), $photos, $removed->all());
    }

    /** Baixa: sai da busca da guarita e libera o chassi; o cadastro fica. */
    public function retire(ElectricVehicle $vehicle, string $reason, User $user): void
    {
        if (! $vehicle->isActive()) {
            return;
        }

        $vehicle->update([
            'active_chassis' => null,
            'retired_at' => now(),
            'retired_by' => $user->id,
            'retired_by_name' => $user->name,
            'retired_reason' => $reason,
        ]);
    }

    public function reactivate(ElectricVehicle $vehicle, User $user): void
    {
        if ($vehicle->isActive()) {
            return;
        }

        $this->assertChassisFree($vehicle->chassis, $vehicle->id);

        $this->guardingChassis(fn () => $vehicle->update([
            'active_chassis' => $vehicle->chassis,
            'retired_at' => null,
            'retired_by' => null,
            'retired_by_name' => null,
            'retired_reason' => null,
            'updated_by' => $user->id,
            'updated_by_name' => $user->name,
        ]));
    }

    /**
     * Grava o cadastro e as fotos juntos. Os arquivos novos são apagados se o
     * banco recusar; os que saem só são apagados depois do commit.
     *
     * @param  list<UploadedFile>  $photos
     * @param  array<ElectricVehiclePhoto>  $removed
     */
    private function persist(ElectricVehicle $vehicle, array $photos, array $removed): ElectricVehicle
    {
        // Antes da transação: reprocessar foto leva segundos.
        $encoded = [];
        foreach (array_values($photos) as $i => $file) {
            $encoded[] = $this->encode($file, count($photos) === 1 ? 'A foto' : 'A foto ' . ($i + 1));
        }

        $disk = Storage::disk(ElectricVehiclePhoto::DISK);
        $written = [];

        try {
            $this->guardingChassis(fn () => DB::transaction(function () use ($vehicle, $encoded, $removed, $disk, &$written) {
                $vehicle->save();

                foreach ($removed as $photo) {
                    $photo->delete();
                }

                $position = (int) $vehicle->photos()->max('position');
                foreach ($encoded as $bytes) {
                    $base = ElectricVehiclePhoto::DIR . '/' . $vehicle->id . '/' . Str::random(32);
                    $row = ['position' => ++$position];

                    foreach (['file' => '.jpg', 'thumb' => '-thumb.jpg'] as $column => $suffix) {
                        $row[$column] = $base . $suffix;
                        $written[] = $row[$column];
                        if (! $disk->put($row[$column], $bytes[$column])) {
                            $this->fail('photos', 'Não foi possível gravar a foto no servidor. Tente de novo ou avise a TI.');
                        }
                    }

                    $vehicle->photos()->create($row);
                }
            }));
        } catch (\Throwable $e) {
            $disk->delete($written);
            throw $e;
        }

        foreach ($removed as $photo) {
            $disk->delete([$photo->file, $photo->thumb]);
        }

        return $vehicle->load('photos');
    }

    /** @return array{file: string, thumb: string} os dois JPEGs */
    private function encode(UploadedFile $file, string $label): array
    {
        $image = $this->reencoder->open($file, $label);

        try {
            return [
                'file' => $this->reencoder->jpeg($image, self::PHOTO_SIDE, 82)['bytes'],
                'thumb' => $this->reencoder->jpeg($image, self::THUMB_SIDE, 75)['bytes'],
            ];
        } finally {
            imagedestroy($image);
        }
    }

    private function memberFields(int $memberId): array
    {
        try {
            $member = $this->members->find($memberId);
        } catch (\Throwable $e) {
            report($e);
            $this->fail('member_id', 'O MultiClubes não respondeu. Tente de novo em alguns minutos.');
        }

        if ($member === null) {
            $this->fail('member_id', 'Sócio não encontrado ou inativo no MultiClubes. Faça a busca de novo.');
        }

        return [
            'member_id' => $member['id'],
            'member_name' => $member['name'],
            'title_code' => $member['title_code'],
            'member_titular' => $member['titular'],
        ];
    }

    private function vehicleFields(array $data): array
    {
        $noChassis = (bool) ($data['no_chassis'] ?? false);
        $chassis = $noChassis ? null : $data['chassis'];

        return [
            'chassis' => $chassis,
            'active_chassis' => $chassis,
            'no_chassis_reason' => $noChassis ? $data['no_chassis_reason'] : null,
            'brand_model' => $data['brand_model'] ?? null,
            'color' => $data['color'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function assertChassisFree(?string $chassis, ?int $exceptId = null): void
    {
        if ($chassis === null) {
            return;
        }

        $other = ElectricVehicle::where('active_chassis', $chassis)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->first();

        if ($other) {
            $this->fail('chassis', "Esta identificação já está cadastrada para {$other->member_name} (matrícula {$other->title_code}). Se a moto mudou de dono, dê baixa naquele cadastro antes.");
        }
    }

    /** Dois envios ao mesmo tempo passam pela conferência; o índice único segura. */
    private function guardingChassis(callable $write): void
    {
        try {
            $write();
        } catch (UniqueConstraintViolationException) {
            $this->fail('chassis', 'Esta identificação acabou de ser cadastrada por outra pessoa. Busque pela identificação para conferir.');
        }
    }

    private function assertPhotoCount(int $count): void
    {
        if ($count < ElectricVehicle::MIN_PHOTOS) {
            $this->fail('photos', 'Inclua pelo menos uma foto do veículo.');
        }
        if ($count > ElectricVehicle::MAX_PHOTOS) {
            $this->fail('photos', 'São no máximo ' . ElectricVehicle::MAX_PHOTOS . ' fotos por veículo.');
        }
    }

    /** @return never */
    private function fail(string $field, string $message): void
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
