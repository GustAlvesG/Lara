# SIV › Motos Elétricas

## O que é

Cadastro das motos e scooters elétricas dos sócios (14/12/2026). Elas **não têm placa**, então a câmera da portaria não as identifica. A secretaria cadastra o sócio, a identificação (normalmente o número do chassi) e de 1 a 3 fotos; a portaria consulta no Lara ou no app da guarita.

> **Nome na tela (23/12/2026):** as telas, as mensagens e o guia dizem **Identificação** (antes, "Chassi"), porque nem toda moto tem o chassi legível e às vezes se usa outro número gravado. No código, no banco e na API o campo continua `chassis` / `active_chassis` / `no_chassis` — não renomeie: a API da guarita depende dele.

É só cadastro e consulta: **não abre cancela nem registra entrada**.

## Permissões

| Permissão | O que abre |
|---|---|
| `siv.motos-eletricas` | Lista, busca, ficha e fotos |
| `siv.motos-eletricas.cadastrar` | Tudo acima, mais cadastrar, editar, dar baixa e reativar |

As duas nascem sem setor (catálogo `App\Authorization\Permissions`, criado no deploy pelo `PermissionCatalogSeeder`) e são liberadas na tela **Setores**. Quem cadastra também consulta: menu e telas de leitura pedem a habilidade composta `acessar-motos-eletricas` (`Permissions::ANY_OF`).

## Telas

| Rota | Nome | O que faz |
|---|---|---|
| `GET /electric-vehicles` | `electric-vehicles.index` | Lista em cartões, 24 por página. `q` (busca) e `status` (`ativos`, `baixados`, `todos`) |
| `GET /electric-vehicles/{id}` | `.show` | Ficha, com as fotos e as outras motos da mesma matrícula |
| `GET /electric-vehicles/{id}/photos/{foto}` | `.photo` | O arquivo da foto; `?size=thumb` para a miniatura |
| `GET /electric-vehicles/create` · `POST /electric-vehicles` | `.create` · `.store` | Cadastro |
| `GET /electric-vehicles/{id}/edit` · `PUT /electric-vehicles/{id}` | `.edit` · `.update` | Edição |
| `PUT /electric-vehicles/{id}/retire` | `.retire` | Baixa, com motivo |
| `PUT /electric-vehicles/{id}/reactivate` | `.reactivate` | Desfaz a baixa |
| `GET /electric-vehicles/members?term=` | `.members` | Busca de sócio do formulário (JSON) |

O formulário (`parking/electric/partials/form`, Alpine `evForm`) envia por `fetch`. Assim, um erro de identificação repetida não faz a pessoa perder as fotos já tiradas. As fotos são reduzidas no aparelho antes de subir.

## Regras

- **Sócio:** titular ou dependente ativo, de título ativo e fora dos tipos especiais (`TitleMemberLookup::EXCLUDED_TITLE_TYPES`). Nome e matrícula vêm do MultiClubes **ao gravar**, nunca do formulário, e ficam copiados no cadastro: a busca funciona com o MultiClubes fora do ar. A cópia não se atualiza sozinha se o sócio mudar de título.
- **Edição:** só volta ao MultiClubes quando o sócio muda.
- **Identificação** (`chassis`): guardada em maiúsculas, só letras e números (5 a 30). Obrigatória, ou **Sem identificação / ilegível** com o motivo.
- **Identificação única entre os ativos:** a coluna `active_chassis` repete a identificação enquanto o cadastro está ativo e tem índice único. Na baixa ela fica nula, e a mesma identificação pode ser cadastrado para outro sócio.
- **Fotos:** de 1 a 3. JPG, PNG ou WEBP de até 15 MB, reprocessadas pelo `App\Services\Images\PhotoReencoder` (gira pelo EXIF, tira a localização, grava JPEG de até 1600 px e miniatura de 480 px). Ficam no disco **privado** `local`, em `storage/app/siv/motos-eletricas/{id}/`, sem URL pública.
- **Nada se exclui:** quem vendeu recebe baixa, que pode ser desfeita. Cadastro com baixa não se edita.

## Busca

`ElectricVehicle::scopeSearch`, a mesma na tela e na guarita:

- matrícula **inteira** (um pedaço traria outra família);
- parte do nome, da marca/modelo ou da cor;
- identificação inteira ou um pedaço de 3 ou mais letras e números, com ou sem espaço e hífen;
- com várias palavras, todas precisam casar, cada uma em qualquer campo ("scooter vermelha").

Na **busca por pessoa** do SIV, o resultado de um sócio mostra também as motos elétricas ativas da matrícula dele (`PersonSearch::electricVehicles`), para quem tem uma das duas permissões.

## API da guarita

Escopo `portaria` (`api_token:portaria`), só consulta e só cadastros ativos. Controller: `Api\ElectricVehicleApiController`.

`GET /api/parking/electric-vehicles?q=<2 a 100 caracteres>` — até 20 resultados:

```json
{
  "ok": true,
  "truncated": false,
  "vehicles": [{
    "id": 7,
    "title_code": "12345",
    "member_name": "Marina Costa",
    "member_type": "titular",
    "chassis": "LX500ABC123",
    "brand_model": "Voltz EV1",
    "color": "Vermelha",
    "photos": [{
      "id": 15,
      "path": "/api/parking/electric-vehicles/7/photos/15",
      "thumb_path": "/api/parking/electric-vehicles/7/photos/15?size=thumb"
    }]
  }]
}
```

- `chassis` (a identificação) vem `null` quando não há identificação ou ela está ilegível. O app da guarita mostra esse campo com o rótulo **Identificação**.
- Termo curto demais ou longo demais: 422 com `error: term_required`.
- A foto (`path`) devolve `image/jpeg` e pede o **mesmo token**. Cadastro com baixa responde 404.
- CPF, telefone, observação e o motivo do "sem identificação" não saem na API.

Mudou o formato? Atualize o prompt [motos-eletricas-consulta-prompt.md](../prompts/LaraExternos/motos-eletricas-consulta-prompt.md).

## Peças

| Arquivo | Papel |
|---|---|
| `app/Services/Parking/ElectricVehicleService.php` | Único caminho de gravação |
| `app/Services/Parking/ElectricVehicleMemberDirectory.php` | Sócios ativos no MultiClubes |
| `app/Services/Images/PhotoReencoder.php` | Reprocessamento de foto (também usado na galeria dos espaços sociais) |
| `app/Models/Parking/ElectricVehicle.php`, `ElectricVehiclePhoto.php` | Models e busca |
| `app/Http/Controllers/Parking/ElectricVehicleController.php` | Telas |
| `app/Http/Controllers/Api/ElectricVehicleApiController.php` | API da guarita |
| `database/migrations/2026_12_14_140000_create_electric_vehicles_tables.php` | Tabelas `electric_vehicles` e `electric_vehicle_photos` |
| `tests/Feature/ElectricVehicleTest.php` | Testes |

## Implantação

O deploy roda a migration (só cria as duas tabelas), o catálogo de permissões e o cache de rotas, e compila os assets. Depois, libere as permissões na tela **Setores**. As fotos estão em `storage/app`: precisam entrar na rotina de backup do servidor.
