<?php

namespace App\Services;

use App\Models\Company\OneOffAccess;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Liberação pontual: a porta de exceção da portaria, para quem chega sem
 * cadastro — nem terceirizado, nem Uber, nem freelancer — e não há tempo de
 * fazer o registro formal.
 *
 * Por ser exceção, é estreita: sem empresa, só no dia em que foi criada.
 * Desde 24/12/2026 vale o dia todo (entra, sai e volta, como o terceirizado),
 * nos locais escolhidos (Clube, ou Clube + Parque Aquático). Quem precisa
 * voltar amanhã precisa de outra liberação — ou, de preferência, do cadastro
 * formal.
 */
class OneOffAccessService
{
    /**
     * @param  array{cpf: string, name: string, reason: string, image?: ?string, access_areas?: list<string>}  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, ?int $userId = null): OneOffAccess
    {
        $cpf = preg_replace('/\D/', '', (string) $data['cpf']);

        // Uma liberação aberta por CPF por dia: ela já vale o dia todo. Para
        // trocar o local ou o motivo, cancele a de hoje e crie outra.
        $open = OneOffAccess::forCpf($cpf)->onDate(today())->open()->first();

        if ($open) {
            throw ValidationException::withMessages([
                'cpf' => 'Já existe uma liberação pontual para este CPF hoje (criada às '
                    . $open->created_at->format('H:i') . '). Para mudar o local, cancele a de hoje e crie outra.',
            ]);
        }

        $access = OneOffAccess::create([
            'cpf' => $cpf,
            'name' => trim($data['name']),
            'reason' => trim($data['reason']),
            'image' => $this->storeImage($data['image'] ?? null),
            'access_date' => today(),
            'created_by_user' => $userId,
        ]);

        $access->syncAccessAreas($data['access_areas'] ?? []);

        return $access;
    }

    /**
     * Cancela a liberação: daqui em diante ela não libera mais. Desde
     * 24/12/2026 pode cancelar depois da primeira entrada (ela valia o dia
     * todo); as entradas já feitas ficam no histórico.
     *
     * @throws ValidationException
     */
    public function cancel(OneOffAccess $access, ?int $userId = null): OneOffAccess
    {
        if ($access->canceled_at === null) {
            $access->forceFill([
                'canceled_at' => now(),
                'canceled_by_user' => $userId,
            ])->save();
        }

        return $access;
    }

    /**
     * Registra uma entrada. Não gasta nada desde 24/12/2026: só confere que a
     * liberação ainda vale (do dia, sem cancelamento — o cancelamento pode ter
     * vindo entre a consulta e o registro) e marca a hora da primeira entrada.
     */
    public function consume(OneOffAccess $access): bool
    {
        $valid = OneOffAccess::whereKey($access->id)
            ->whereDate('access_date', today()->toDateString())
            ->open()
            ->exists();

        if ($valid) {
            OneOffAccess::whereKey($access->id)->whereNull('used_at')->update(['used_at' => now()]);
            $access->refresh();
        }

        return $valid;
    }

    /**
     * Troca a foto em data URL pelo nome do arquivo gravado em `public/images`
     * — o mesmo destino das fotos de terceirizados e freelancers.
     *
     * @throws ValidationException
     */
    private function storeImage(?string $dataUrl): ?string
    {
        if (blank($dataUrl)) {
            return null;
        }

        // O tipo é lido dos bytes, não do cabeçalho do data URL: é o arquivo
        // que o navegador vai abrir.
        [, $encoded] = array_pad(explode(',', $dataUrl, 2), 2, '');
        $bytes = base64_decode($encoded, true);
        $info = $bytes !== false ? @getimagesizefromstring($bytes) : false;

        $extension = match ($info['mime'] ?? null) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        if ($extension === null) {
            throw ValidationException::withMessages([
                'image' => 'A foto enviada não é uma imagem válida. Tire a foto de novo ou importe outro arquivo.',
            ]);
        }

        $name = 'one_off_' . Str::uuid() . '.' . $extension;
        file_put_contents(public_path('images/' . $name), $bytes);

        return $name;
    }
}
