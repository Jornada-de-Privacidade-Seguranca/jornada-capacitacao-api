<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PasswordRecoveryCode extends JornadaModel
{
    protected $table = 'TB_CODIGO_RECUPERACAO_SENHA';

    protected $primaryKey = 'PK_CODIGO_RECUPERACAO';

    protected $fillable = [
        'FK_USUARIO',
        'DS_HASH',
        'DH_CRIADO_EM',
        'DH_USADO_EM',
    ];

    protected $casts = [
        'DH_CRIADO_EM' => 'datetime',
        'DH_USADO_EM' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'FK_USUARIO', 'PK_USUARIO');
    }
}
