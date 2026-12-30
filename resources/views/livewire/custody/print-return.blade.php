<div>
    <div class="no-print">
        <button onclick="window.print()" class="btn-print">Imprimir</button>
        <button onclick="window.close()" class="btn-back">Fechar</button>
    </div>

    <div id="conteudo" role="main" tabindex="-1">
    <div class="print-container">
        <div class="text-center border-b mb-4" style="padding-bottom: 15px;">
            <div class="text-xl font-bold mb-2">COMANDO DA AERONÁUTICA</div>
            <div class="text-lg font-bold mb-2">GRUPAMENTO DE APOIO CAMPO GRANDE</div>
            <div class="mb-2">SEÇÃO DE TECNOLOGIA DA INFORMAÇÃO</div>
            <div class="text-sm" style="color: #666;">Sistema de Gestão de Ativos de TI - SGTI-GAC</div>
        </div>

        <h1 class="text-xl font-bold text-center" style="margin: 20px 0;">COMPROVANTE DE DEVOLUÇÃO DE MATERIAL</h1>

        {{-- Tudo sai do texto selado: é o que valia no dia da devolução --}}
        <table style="margin-bottom: 20px;">
            <tbody>
                <tr><td class="font-bold" style="width: 30%;">Nº da Cautela:</td><td class="text-lg font-bold">{{ $data['cautela'] }}</td></tr>
                <tr><td class="font-bold">Devolvido por:</td><td>{{ $data['militar'] }}{{ $data['id_militar'] ? ' (ID '.$data['id_militar'].')' : '' }}</td></tr>
                <tr><td class="font-bold">Recebido por:</td><td>{{ $data['recebido_por'] ?: '-' }}</td></tr>
                <tr><td class="font-bold">Data e hora:</td><td>{{ $custodyReturn->returnedAt()->format('d/m/Y H:i:s') }}</td></tr>
                <tr><td class="font-bold">Motivo:</td><td>{{ $data['motivo'] ?? 'Não informado' }}</td></tr>
            </tbody>
        </table>

        <div class="font-bold text-lg border-b mb-2" style="text-transform: uppercase; padding-bottom: 5px;">Material devolvido</div>
        <table style="margin-bottom: 20px;">
            <thead>
                <tr class="bg-gray">
                    <th style="width: 8%;">Item</th>
                    <th style="width: 25%;">BMP / QR Code</th>
                    <th>Descrição do Material</th>
                    <th style="width: 20%;">Nº Série</th>
                </tr>
            </thead>
            <tbody>
                @foreach($data['itens'] as $item)
                    <tr>
                        <td class="text-center font-bold">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                        <td class="font-mono text-sm">
                            @if($item['bmp'])
                                <strong>BMP {{ $item['bmp'] }}</strong><br>
                            @endif
                            {{ $item['codigo'] }}
                        </td>
                        <td>{{ $item['nome'] }}</td>
                        <td class="font-mono text-sm">{{ $item['serie'] ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div style="border: 1px solid #000; padding: 12px; margin-bottom: 20px; page-break-inside: avoid;">
            <div class="font-bold">Selo de autenticidade (HMAC-SHA256)</div>
            <div class="font-mono text-sm" style="margin: 6px 0; overflow-wrap: anywhere;">{{ $custodyReturn->readableSeal() }}</div>
            <div class="text-sm">Conferência na emissão deste papel: <strong>{{ $status->label() }}</strong></div>
            <div class="text-xs">Para conferir depois, abra a cautela no sistema, veja Devoluções e compare o código com este.</div>
        </div>

        <table style="margin-top: 40px; page-break-inside: avoid;">
            <tbody>
                <tr>
                    @foreach([[$data['militar'], 'DEVOLVI O MATERIAL ACIMA'], [$data['recebido_por'] ?: 'SEÇÃO DE TECNOLOGIA DA INFORMAÇÃO', 'RECEBI O MATERIAL ACIMA']] as [$name, $role])
                        <td style="width: 50%; text-align: center; padding: 20px; border: none;">
                            <div style="border-top: 1px solid #000; padding-top: 10px; margin-top: 50px;">
                                <strong>{{ $name }}</strong><br>
                                <span class="text-sm">{{ $role }}</span>
                            </div>
                        </td>
                    @endforeach
                </tr>
            </tbody>
        </table>

        <div style="margin-top: 20px; text-align: center; font-size: 9pt; color: #666; border-top: 1px solid #ccc; padding-top: 15px;">
            Impresso em {{ now()->format('d/m/Y H:i:s') }} | Cautela Nº {{ $data['cautela'] }}
        </div>
    </div>
    </div>
</div>
