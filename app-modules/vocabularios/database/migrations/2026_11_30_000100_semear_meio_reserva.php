<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Modules\Core\Tenancy\TenantContext;
use Modules\Tenancy\Models\Entity;
use Modules\Vocabularios\Models\Vocabulario;

/**
 * Meio "Reserva" (protegido): marca a transferência entre o saldo e a reserva
 * ("Reserva + Entrada" guarda, "Reserva + Saida" resgata). As instâncias novas
 * já nascem com ele (Dominios::PADRAO); aqui ele entra só nas que já existem.
 * Não usa `semear` de propósito: ela recriaria valores padrão que o usuário apagou.
 */
return new class extends Migration
{
    public function up(): void
    {
        Entity::query()->pluck('ent_id')->each(function (string $id): void {
            TenantContext::runAs($id, function (): void {
                $voc = Vocabulario::query()->withTrashed()->firstOrCreate(
                    ['voc_dominio' => 'mov_meio', 'voc_valor' => 'Reserva'],
                    ['voc_cor' => null, 'voc_ordem' => 60, 'voc_protegido' => true],
                );
                if ($voc->trashed()) {
                    $voc->restore();
                }
            });
        });
    }

    public function down(): void
    {
        // Não apaga: movimentações já gravadas com "Reserva" dependem do valor.
    }
};
