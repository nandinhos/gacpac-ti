<?php

/**
 * Etiquetas com QR Code, em folha A4. A quantidade por folha é `columns` x `rows`.
 */
return [
    'columns' => 3,
    'rows' => 7,

    // Teto por impressão: acima disso o gerador de PDF demora e gasta memória demais.
    'max_per_print' => 100,
];
