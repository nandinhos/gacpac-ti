<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Enums\ConfigurationSource;
use App\Enums\DischargeReason;
use App\Enums\PhotoMoment;
use App\Models\Asset;
use App\Models\AssetConfigurationChange;
use App\Models\AssetCorrection;
use App\Models\AssetDischarge;
use App\Models\AssetPhoto;
use App\Models\Category;
use App\Models\CustodyDocument;
use App\Models\CustodyLog;
use App\Models\CustodyReturn;
use App\Models\InventoryAsset;
use App\Models\InventoryRecord;
use App\Models\MaintenanceRecord;
use App\Models\ReopenHistory;
use App\Models\Sector;
use App\Models\UncataloguedItem;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Único lugar que grava is_demo. A coluna fica fora de $fillable, por isso a carga roda
 * com Model::unguarded.
 */
class DemoDataService
{
    public function __construct(
        private SectorService $sectors,
        private CategoryService $categories,
        private UserService $users,
        private AssetService $assets,
        private CustodyService $custodies,
        private InventoryService $inventories,
        private MaintenanceService $maintenances,
        private AssetCorrectionService $corrections,
        private AssetDischargeService $discharges,
        private AssetConfigurationService $configurations,
    ) {}

    /**
     * Carrega o conjunto de exemplo. Devolve false se ele já existe.
     */
    public function load(): bool
    {
        return DB::transaction(function () {
            // Duas cargas ao mesmo tempo passariam as duas pela conferência abaixo.
            DB::statement("select pg_advisory_xact_lock(hashtext('demo.load'))");

            // Usuário nunca é apagado pelas telas, então marca bem que a carga já aconteceu.
            if (User::where('is_demo', true)->exists()) {
                return false;
            }

            Model::unguarded(fn () => $this->create());

            return true;
        });
    }

    /**
     * Apaga só o que é exemplo. Se um registro real depender de algum deles, nada é apagado
     * e os conflitos são devolvidos.
     *
     * @return array<int, string>
     */
    public function clear(): array
    {
        $files = [];

        $conflicts = DB::transaction(function () use (&$files) {
            // Ninguém grava entre a conferência e a exclusão: a cascata não alcança dado novo.
            DB::statement('lock table sectors, categories, users, assets, custody_logs, custody_assets, custody_returns, custody_documents, inventory_records, inventory_assets, inventory_commission_members, reopen_history, maintenance_records, uncatalogued_items, asset_photos, asset_corrections, asset_discharges, asset_configuration_changes in share row exclusive mode');

            $conflicts = $this->conflicts();

            if ($conflicts === []) {
                $files = $this->files();
                $this->purge();
            }

            return $conflicts;
        });

        // Arquivo não volta com rollback, por isso só sai depois do commit.
        foreach ($files as $disk => $paths) {
            Storage::disk($disk)->delete($paths);
        }

        return $conflicts;
    }

    private function create(): void
    {
        $demo = ['is_demo' => true];

        $sectors = collect([
            'CHF' => 'Chefia',
            'ATI' => 'Assessoria de Tecnologia da Informação',
            'SAD' => 'Seção Administrativa',
            'ALM' => 'Depósito de material de TI',
        ])->map(fn (string $description, string $code) => $this->sectors->create($demo + [
            'name' => "{$code} (exemplo)",
            'code' => "EX-{$code}",
            'description' => $description,
            'is_active' => true,
        ]));

        $categories = collect([
            'Computação' => 'Desktops, notebooks, servidores e tablets',
            'Periféricos' => 'Monitores, teclados, mouses e impressoras',
            'Comunicações' => 'Switches, roteadores e access points',
            'Energia' => 'Nobreaks, estabilizadores e fontes',
        ])->map(fn (string $description, string $name) => $this->categories->create($demo + [
            'name' => "{$name} (exemplo)",
            'description' => $description,
        ]));

        $categories->put('Monitores', $this->categories->create($demo + [
            'name' => 'Monitores (exemplo)',
            'parent_id' => $categories['Periféricos']->id,
        ]));

        $users = collect([
            'beatriz' => ['Beatriz Almeida', 'Major Especialista', 'ATI'],
            'fernando' => ['Fernando Oliveira', 'Segundo-Sargento BCT', 'ATI'],
            'patricia' => ['Patrícia Souza', 'Terceiro-Sargento SAD', 'SAD'],
            'ricardo' => ['Ricardo Goulart', 'Coronel Aviador', 'CHF'],
        ])->map(fn (array $user, string $login) => $this->users->create($demo + [
            'name' => $user[0],
            'rank' => $user[1],
            'sector_id' => $sectors[$user[2]]->id,
            'email' => "{$login}@exemplo.invalid",
            // Senha aleatória que ninguém guarda: essas contas não entram.
            'password' => Str::random(64),
            'is_military' => true,
            'is_active' => true,
        ]));

        $assets = collect([
            ['Desktop Dell Vostro 3888', 'Computação', 'CHF', 'COMPUTADOR', 'Dell'],
            ['Notebook Dell Latitude 7420', 'Computação', 'ATI', 'NOTEBOOK', 'Dell'],
            ['Servidor Dell PowerEdge R750', 'Computação', 'ATI', 'SERVIDOR', 'Dell'],
            ['Monitor LG UltraGear 27"', 'Monitores', 'ATI', 'MONITOR', 'LG'],
            ['Impressora Brother MFC-L8900CDW', 'Periféricos', 'SAD', 'IMPRESSORA', 'Brother'],
            ['Roteador TP-Link Archer AX50', 'Comunicações', 'ATI', 'ROTEADOR', 'TP-Link'],
            ['Nobreak APC Smart-UPS 3000VA', 'Energia', 'ATI', 'OUTROS', 'APC'],
            ['Scanner Fujitsu ScanSnap iX160', 'Periféricos', 'ALM', 'SCANNER', 'Fujitsu'],
        ])->map(fn (array $asset, int $i) => $this->assets->create($demo + [
            'qr_code' => sprintf('EXEMPLO-%04d', $i + 1),
            'patrimony_number' => sprintf('EX-PAT-%04d', $i + 1),
            'serial_number' => sprintf('EX-SN-%04d', $i + 1),
            'name' => $asset[0],
            'category_id' => $categories[$asset[1]]->id,
            'category' => $categories[$asset[1]]->name,
            'sector_id' => $sectors[$asset[2]]->id,
            'type' => $asset[3],
            'brand' => $asset[4],
            'condition' => 'BOM',
            'status' => AssetStatus::DISPONIVEL,
            'acquisition_date' => now()->subYears(2),
        ]));

        $upgraded = $this->upgradedComputer($demo, $categories['Computação'], $sectors['ATI'], $users['fernando']);

        // Cautela aberta, emitida depois do upgrade: o termo sai com a configuração nova.
        $this->custodies->create($demo + [
            'user_id' => $users['fernando']->id,
            'checkout_date' => now()->subDays(10)->toDateString(),
            'notes' => 'Equipamentos para trabalho remoto',
        ], [$assets[1]->id, $assets[3]->id, $upgraded->id]);

        // Cautela baixada.
        $returned = $this->custodies->create($demo + [
            'user_id' => $users['patricia']->id,
            'checkout_date' => now()->subDays(40)->toDateString(),
            'notes' => 'Equipamentos para apresentação',
        ], [$assets[0]->id]);
        $this->custodies->checkin($returned);

        // Manutenção vencida: o ativo segue em manutenção.
        $this->maintenances->create($demo + [
            'asset_id' => $assets[6]->id,
            'type' => 'preventiva',
            'date' => now()->subMonths(6),
            'description' => 'Troca do banco de baterias',
            'performed_by' => 'Seção Técnica',
            'cost' => 850,
            'next_maintenance_date' => now()->subDays(10),
        ]);

        // Inventário aberto.
        $open = $this->inventories->create($demo + [
            'commission_number' => 'EXEMPLO-INV-001',
            'sector_id' => $sectors['ATI']->id,
            'responsible_user_id' => $users['beatriz']->id,
            'start_date' => now()->subDays(5),
            'status' => 'Em Andamento',
            'is_commission' => true,
            'notes' => 'Inventário do setor de TI',
        ]);
        $open->commissionMembers()->attach([$users['beatriz']->id, $users['fernando']->id]);
        $open->assets()->attach([$assets[1]->id, $assets[2]->id]);
        UncataloguedItem::create($demo + [
            'inventory_id' => $open->id,
            'description' => 'Switch de 8 portas sem plaqueta',
            'found_date' => now(),
            'created_by_user_id' => $users['fernando']->id,
        ]);

        // Inventário concluído.
        $done = $this->inventories->create($demo + [
            'commission_number' => 'EXEMPLO-INV-002',
            'sector_id' => $sectors['SAD']->id,
            'responsible_user_id' => $users['patricia']->id,
            'start_date' => now()->subDays(30),
            'end_date' => now()->subDays(25),
            'status' => 'Concluído',
            'notes' => 'Inventário do setor administrativo',
        ]);
        $done->assets()->attach($assets[4]->id);

        $path = "asset-photos/{$assets[1]->id}/exemplo.png";
        Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        AssetPhoto::create($demo + [
            'asset_id' => $assets[1]->id,
            'url' => $path,
            'caption' => 'Foto de exemplo',
            'mime_type' => 'image/png',
            'is_primary' => true,
            'uploaded_at' => now(),
        ]);

        // Desktop que veio com uma configuração e hoje tem outra.
        foreach ([
            [ConfigurationSource::FABRICA, ['PROCESSADOR' => 'Core i5-10400', 'MEMORIA' => '8 GB DDR4', 'ARMAZENAMENTO' => 'HD 1 TB'], now()->subYears(2)],
            [ConfigurationSource::LEVANTAMENTO, ['MEMORIA' => '16 GB DDR4', 'ARMAZENAMENTO' => 'SSD 480 GB'], now()->subDays(20)],
        ] as [$source, $values, $date]) {
            $this->configurations->record($assets[0], $source, $values, $date->toDateString(), $users['fernando'], attributes: $demo);
        }

        // Correção de erro de digitação, com o documento que a comprova.
        $document = tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($document, Pdf::loadHTML('<h1>Documento comprobatório de exemplo</h1>')->output());

        try {
            $this->corrections->correct(
                $assets[7],
                ['name' => 'Scanner Fujitsu ScanSnap iX1600'],
                'Modelo digitado sem o último zero.',
                new UploadedFile($document, 'documento-de-exemplo.pdf', 'application/pdf', test: true),
                $users['beatriz'],
                $demo,
            );

            // Ativo que já saiu da carga, com o documento que autorizou.
            $this->discharges->discharge(
                $this->assets->create($demo + [
                    'qr_code' => 'EXEMPLO-0010',
                    'patrimony_number' => 'EX-PAT-0010',
                    'serial_number' => 'EX-SN-0010',
                    'name' => 'Monitor CRT Samsung SyncMaster 17"',
                    'category_id' => $categories['Monitores']->id,
                    'category' => $categories['Monitores']->name,
                    'sector_id' => $sectors['ALM']->id,
                    'type' => 'MONITOR',
                    'brand' => 'Samsung',
                    'condition' => 'SUCATA',
                    'status' => AssetStatus::DISPONIVEL,
                    'acquisition_date' => now()->subYears(18),
                ]),
                DischargeReason::OBSOLETO->value,
                'Tecnologia fora de uso, sem peça de reposição no mercado.',
                new UploadedFile($document, 'termo-de-descarga-de-exemplo.pdf', 'application/pdf', test: true),
                false,
                $users['beatriz'],
                $demo,
            );
        } finally {
            unlink($document);
        }
    }

    /**
     * O computador que mostra o ciclo inteiro: fábrica, upgrade com fotos e, depois, cautela.
     */
    private function upgradedComputer(array $demo, Category $category, Sector $sector, User $author): Asset
    {
        $asset = $this->assets->create($demo + [
            'qr_code' => 'EXEMPLO-0009',
            'patrimony_number' => 'EX-PAT-0009',
            'serial_number' => 'EX-SN-0009',
            'name' => 'Desktop HP ProDesk 400',
            'category_id' => $category->id,
            'category' => $category->name,
            'sector_id' => $sector->id,
            'type' => 'COMPUTADOR',
            'brand' => 'HP',
            'condition' => 'BOM',
            'status' => AssetStatus::DISPONIVEL,
            'acquisition_date' => now()->subYears(2),
        ]);

        $this->configurations->record($asset, ConfigurationSource::FABRICA, [
            'PROCESSADOR' => 'Core i5-9500', 'MEMORIA' => '8 GB DDR4', 'ARMAZENAMENTO' => 'HD 500 GB',
        ], now()->subYears(2)->toDateString(), $author, attributes: $demo);

        $files = [];
        $photo = function (string $name, array $color) use (&$files): UploadedFile {
            $files[] = $path = tempnam(sys_get_temp_dir(), 'demo');
            $image = imagecreatetruecolor(480, 360);
            imagefill($image, 0, 0, imagecolorallocate($image, ...$color));
            imagestring($image, 5, 40, 170, $name, imagecolorallocate($image, 255, 255, 255));
            imagepng($image, $path);

            return new UploadedFile($path, "{$name}.png", 'image/png', test: true);
        };

        try {
            $this->maintenances->create($demo + [
                'asset_id' => $asset->id,
                'type' => 'corretiva',
                'date' => now()->subDays(15)->toDateString(),
                'description' => 'Ampliação de memória e troca de disco',
                'performed_by' => 'Seção Técnica',
                'cost' => 620,
                'is_upgrade' => true,
                'components' => ['MEMORIA' => '16 GB DDR4', 'ARMAZENAMENTO' => 'SSD 480 GB'],
                'photos' => [
                    PhotoMoment::ANTES->value => [$photo('antes', [120, 60, 30])],
                    PhotoMoment::DEPOIS->value => [$photo('depois', [30, 100, 60])],
                ],
            ], $author, $demo);
        } finally {
            array_map(unlink(...), $files);
        }

        $this->maintenances->conclude($asset);

        return $asset->refresh();
    }

    /**
     * Todo caminho pelo qual um registro real depende de um de exemplo. Consulta direto a
     * tabela para alcançar também os excluídos logicamente.
     *
     * @return array<int, string>
     */
    private function conflicts(): array
    {
        $conflicts = [];

        // [tabela real, chave estrangeira, tabela de exemplo, mensagem]
        $references = [
            ['assets', 'sector_id', 'sectors', 'Ativo #%d está em um setor de exemplo (#%d).'],
            ['assets', 'category_id', 'categories', 'Ativo #%d usa uma categoria de exemplo (#%d).'],
            ['assets', 'custodian_user_id', 'users', 'Ativo #%d está com um usuário de exemplo (#%d).'],
            ['assets', 'upgrade_parts_checked_by', 'users', 'Ativo #%d teve as peças conferidas por um usuário de exemplo (#%d).'],
            ['users', 'sector_id', 'sectors', 'Usuário #%d está em um setor de exemplo (#%d).'],
            ['categories', 'parent_id', 'categories', 'Subcategoria #%d pertence a uma categoria de exemplo (#%d).'],
            ['custody_logs', 'user_id', 'users', 'Cautela #%d é de um usuário de exemplo (#%d).'],
            ['inventory_records', 'sector_id', 'sectors', 'Inventário #%d é de um setor de exemplo (#%d).'],
            ['inventory_records', 'responsible_user_id', 'users', 'Inventário #%d tem um responsável de exemplo (#%d).'],
            ['maintenance_records', 'asset_id', 'assets', 'Manutenção #%d é de um ativo de exemplo (#%d).'],
            ['maintenance_records', 'annulled_by', 'users', 'Manutenção #%d foi anulada por um usuário de exemplo (#%d).'],
            ['uncatalogued_items', 'inventory_id', 'inventory_records', 'Item não catalogado #%d está em um inventário de exemplo (#%d).'],
            ['uncatalogued_items', 'created_by_user_id', 'users', 'Item não catalogado #%d foi registrado por um usuário de exemplo (#%d).'],
        ];

        foreach ($references as [$table, $key, $target, $message]) {
            DB::table($table)->where('is_demo', false)->whereIn($key, $this->demoIds($target))->orderBy('id')
                ->get()
                ->each(function (object $row) use (&$conflicts, $key, $message) {
                    // O excluído não aparece em tela nenhuma: sem o aviso, ninguém o acharia.
                    $conflicts[] = sprintf($message, $row->id, $row->{$key}).(($row->deleted_at ?? null) ? ' (registro já excluído)' : '');
                });
        }

        // Correção de ativo de exemplo sai junto com ele: não há como excluí-la pela aplicação.
        DB::table('asset_corrections')
            ->whereIn('user_id', $this->demoIds('users'))
            ->whereNotIn('asset_id', $this->demoIds('assets'))
            ->orderBy('id')
            ->get(['id', 'user_id'])
            ->each(function (object $row) use (&$conflicts) {
                $conflicts[] = "Correção #{$row->id} foi feita por um usuário de exemplo (#{$row->user_id}).";
            });

        // Descarga segue a mesma regra.
        DB::table('asset_discharges')
            ->whereIn('user_id', $this->demoIds('users'))
            ->whereNotIn('asset_id', $this->demoIds('assets'))
            ->orderBy('id')
            ->get(['id', 'user_id'])
            ->each(function (object $row) use (&$conflicts) {
                $conflicts[] = "Descarga #{$row->id} foi feita por um usuário de exemplo (#{$row->user_id}).";
            });

        // Configuração segue a regra da correção: a do ativo de exemplo sai junto com ele.
        DB::table('asset_configuration_changes')
            ->whereNotIn('asset_id', $this->demoIds('assets'))
            ->where(fn ($query) => $query->whereIn('user_id', $this->demoIds('users'))
                ->orWhereIn('annulled_by', $this->demoIds('users')))
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use (&$conflicts) {
                $conflicts[] = "Configuração #{$id} foi registrada ou anulada por um usuário de exemplo.";
            });

        // Foto comum de um ativo de exemplo trava a limpeza, até ser excluída na tela. A de evidência
        // não tem como ser excluída pela aplicação: sai junto com o ativo, como a configuração.
        DB::table('asset_photos')
            ->where('is_demo', false)
            ->whereNull('moment')
            ->whereNull('deleted_at')
            ->whereIn('asset_id', $this->demoIds('assets'))
            ->orderBy('id')
            ->get(['id', 'asset_id'])
            ->each(function (object $row) use (&$conflicts) {
                $conflicts[] = "Foto #{$row->id} é de um ativo de exemplo (#{$row->asset_id}).";
            });

        DB::table('asset_photos')
            ->whereNotIn('asset_id', $this->demoIds('assets'))
            ->where(fn ($query) => $query->whereIn('user_id', $this->demoIds('users'))
                ->orWhereIn('annulled_by', $this->demoIds('users')))
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use (&$conflicts) {
                $conflicts[] = "Foto #{$id} foi enviada ou anulada por um usuário de exemplo.";
            });

        // Cautela e ativo de origens diferentes, nos dois sentidos: apagar mexeria no histórico real.
        DB::table('custody_assets')
            ->join('custody_logs', 'custody_logs.id', '=', 'custody_assets.custody_log_id')
            ->join('assets', 'assets.id', '=', 'custody_assets.asset_id')
            ->whereColumn('custody_logs.is_demo', '!=', 'assets.is_demo')
            ->orderBy('custody_logs.id')
            ->get(['custody_logs.id as custody', 'assets.id as asset', 'assets.is_demo'])
            ->each(function (object $row) use (&$conflicts) {
                $conflicts[] = $row->is_demo
                    ? "Cautela #{$row->custody} contém o ativo de exemplo #{$row->asset}."
                    : "Cautela de exemplo #{$row->custody} contém o ativo real #{$row->asset}.";
            });

        DB::table('custody_assets')
            ->join('custody_logs', 'custody_logs.id', '=', 'custody_assets.custody_log_id')
            ->where('custody_logs.is_demo', false)
            ->where(fn ($query) => $query->whereIn('returned_by', $this->demoIds('users'))
                ->orWhereIn('added_by', $this->demoIds('users')))
            ->orderBy('custody_logs.id')
            ->distinct()
            ->pluck('custody_logs.id')
            ->each(function (int $id) use (&$conflicts) {
                $conflicts[] = "Cautela #{$id} teve item devolvido ou incluído por um usuário de exemplo.";
            });

        DB::table('custody_documents')
            ->whereNotIn('custody_log_id', $this->demoIds('custody_logs'))
            ->where(fn ($query) => $query->whereIn('uploaded_by', $this->demoIds('users'))
                ->orWhereIn('removed_by', $this->demoIds('users')))
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use (&$conflicts) {
                $conflicts[] = "Documento de cautela #{$id} foi enviado ou removido por um usuário de exemplo.";
            });

        DB::table('inventory_assets')
            ->join('inventory_records', 'inventory_records.id', '=', 'inventory_assets.inventory_id')
            ->where('inventory_records.is_demo', false)
            ->whereIn('inventory_assets.asset_id', $this->demoIds('assets'))
            ->get(['inventory_id', 'asset_id'])
            ->each(function (object $row) use (&$conflicts) {
                $conflicts[] = "Inventário #{$row->inventory_id} contém o ativo de exemplo #{$row->asset_id}.";
            });

        DB::table('inventory_commission_members')
            ->join('inventory_records', 'inventory_records.id', '=', 'inventory_commission_members.inventory_record_id')
            ->where('inventory_records.is_demo', false)
            ->whereIn('military_user_id', $this->demoIds('users'))
            ->get(['inventory_record_id', 'military_user_id'])
            ->each(function (object $row) use (&$conflicts) {
                $conflicts[] = "Comissão do inventário #{$row->inventory_record_id} tem um usuário de exemplo (#{$row->military_user_id}).";
            });

        DB::table('reopen_history')
            ->join('inventory_records', 'inventory_records.id', '=', 'reopen_history.inventory_id')
            ->where('inventory_records.is_demo', false)
            ->whereIn('reopened_by_user_id', $this->demoIds('users'))
            ->get(['inventory_id', 'reopened_by_user_id'])
            ->each(function (object $row) use (&$conflicts) {
                $conflicts[] = "Inventário #{$row->inventory_id} foi reaberto por um usuário de exemplo (#{$row->reopened_by_user_id}).";
            });

        return $conflicts;
    }

    private function demoIds(string $table)
    {
        return DB::table($table)->where('is_demo', true)->select('id');
    }

    /**
     * @return array<string, array<int, string>> caminhos por disco
     */
    private function files(): array
    {
        $signedTerms = CustodyLog::withTrashed()->where('is_demo', true)->get()->map->signedTermPath()->filter()
            ->merge(DB::table('custody_documents')->whereIn('custody_log_id', $this->demoIds('custody_logs'))->pluck('path'))->unique();

        $documents = AssetCorrection::whereIn('asset_id', $this->demoIds('assets'))->pluck('document_path')
            ->merge(AssetDischarge::whereIn('asset_id', $this->demoIds('assets'))->pluck('document_path'));

        return [
            'local' => AssetPhoto::withTrashed()->where('is_demo', true)->orWhereIn('asset_id', $this->demoIds('assets'))->pluck('url')->merge($signedTerms)->merge($documents)->values()->all(),
            'public' => User::where('is_demo', true)->whereNotNull('profile_photo_path')->pluck('profile_photo_path')->all(),
        ];
    }

    /**
     * Exclui pelo query builder: sem eventos (não gera auditoria nova) e sem soft delete.
     */
    private function purge(): void
    {
        $this->purgeTraces();

        // Antes da configuração e da manutenção: a foto aponta para as duas.
        DB::table('asset_photos')->where('is_demo', true)->orWhereIn('asset_id', $this->demoIds('assets'))->delete();
        DB::table('asset_corrections')->whereIn('asset_id', $this->demoIds('assets'))->delete();
        DB::table('asset_discharges')->whereIn('asset_id', $this->demoIds('assets'))->delete();
        DB::table('asset_configuration_changes')->whereIn('asset_id', $this->demoIds('assets'))->delete();

        // A ordem respeita as chaves: quem aponta sai antes. As tabelas de ligação saem em cascata.
        foreach ([
            'maintenance_records', 'uncatalogued_items', 'inventory_records',
            'custody_logs', 'assets', 'categories', 'users', 'sectors',
        ] as $table) {
            DB::table($table)->where('is_demo', true)->delete();
        }
    }

    /**
     * Notificações, tokens, sessões, papéis e auditoria: não têm chave que os leve junto.
     */
    private function purgeTraces(): void
    {
        $userIds = $this->demoIds('users')->pluck('id');
        $morph = (new User)->getMorphClass();

        DB::table('notifications')->where('notifiable_type', $morph)->whereIn('notifiable_id', $userIds)->delete();

        // Usuário real também pode ter sido avisado sobre um registro de exemplo.
        foreach (['asset_id' => 'assets', 'custody_id' => 'custody_logs', 'inventory_id' => 'inventory_records'] as $key => $table) {
            $ids = $this->demoIds($table)->pluck('id')->map(fn ($id) => (string) $id);

            DB::table('notifications')->whereIn(DB::raw("data::jsonb->>'{$key}'"), $ids)->delete();
        }

        DB::table('personal_access_tokens')->where('tokenable_type', $morph)->whereIn('tokenable_id', $userIds)->delete();
        DB::table('sessions')->whereIn('user_id', $userIds)->delete();
        DB::table('password_reset_tokens')
            ->whereIn('email', DB::table('users')->where('is_demo', true)->select('email'))
            ->delete();

        foreach (['model_has_roles', 'model_has_permissions'] as $table) {
            DB::table($table)->where('model_type', $morph)->whereIn('model_id', $userIds)->delete();
        }

        $audited = [];

        foreach ([Asset::class, Category::class, CustodyLog::class, InventoryRecord::class, MaintenanceRecord::class, Sector::class, UncataloguedItem::class, User::class] as $model) {
            $audited[$model] = $this->demoIds((new $model)->getTable());
        }

        // Estes saem junto com o registro de exemplo a que pertencem.
        foreach ([
            AssetPhoto::class => ['asset_id', 'assets'],
            AssetCorrection::class => ['asset_id', 'assets'],
            AssetDischarge::class => ['asset_id', 'assets'],
            AssetConfigurationChange::class => ['asset_id', 'assets'],
            CustodyReturn::class => ['custody_log_id', 'custody_logs'],
            CustodyDocument::class => ['custody_log_id', 'custody_logs'],
            InventoryAsset::class => ['inventory_id', 'inventory_records'],
            ReopenHistory::class => ['inventory_id', 'inventory_records'],
        ] as $model => [$key, $parent]) {
            $audited[$model] = DB::table((new $model)->getTable())->whereIn($key, $this->demoIds($parent))->select('id');
        }

        foreach ($audited as $model => $ids) {
            DB::table('audit_logs')->where('auditable_type', $model)->whereIn('auditable_id', $ids)->delete();
        }
    }
}
