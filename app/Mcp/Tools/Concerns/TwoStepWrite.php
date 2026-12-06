<?php

namespace App\Mcp\Tools\Concerns;

use App\Mcp\Support\AuditLogger;
use App\Mcp\Support\ConfirmationStore;
use App\Mcp\Support\PlanRenderer;
use App\Models\User;
use App\Services\Mcp\ChangeConflictException;
use App\Services\Mcp\ChangePlan;
use App\Services\Mcp\ChangeWriter;
use Closure;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Yazma araçlarının iki adımlı akışı: confirmation_token yoksa ÖNİZLEME (hiçbir şey yazılmaz),
 * varsa aynı argümanlarla UYGULAMA (token tek kullanımlık, veri değiştiyse reddedilir).
 */
trait TwoStepWrite
{
    /**
     * @param  array<string, mixed>  $args  Doğrulanmış/normalleştirilmiş argümanlar (confirmation_token HARİÇ).
     * @param  Closure(): ChangePlan  $planner
     * @param  (Closure(User, ChangePlan): string)|null  $applier  Varsayılan: ChangeWriter::commit
     */
    protected function twoStep(Request $request, string $tool, array $args, Closure $planner, ?Closure $applier = null): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Kimlik doğrulanamadı.');
        }

        if ($problem = ConfirmationStore::ensurePersistentDriver()) {
            return Response::error($problem);
        }

        $plan = $planner();
        $token = trim((string) $request->get('confirmation_token', ''));
        $store = app(ConfirmationStore::class);

        if ($token === '') {
            app(AuditLogger::class)->preview($user, $tool, $args);

            $body = "## ÖNİZLEME (hiçbir şey yazılmadı)\n\n".PlanRenderer::table($plan);

            if ($plan->hasErrors()) {
                return Response::text($body);
            }

            if ($plan->isEmpty()) {
                return Response::text($body."\n\nDeğiştirilecek bir şey yok; onay token'ı verilmedi.");
            }

            $newToken = $store->issue($user->id, $tool, $args, $plan->fingerprint());
            $ttl = (int) config('mcp_admin.confirmation_ttl_minutes', 10);

            return Response::text($body."\n\nconfirmation_token: `{$newToken}` ({$ttl} dk geçerli, tek kullanımlık)\n\n"
                .'Kullanıcı bu değişikliği AÇIKÇA onaylarsa, AYNI argümanlara bu confirmation_token\'ı ekleyerek aracı tekrar çağırın. Onay yoksa çağırmayın.');
        }

        // --- Uygulama ---
        if ($plan->hasErrors()) {
            return Response::error("Uygulanamaz:\n".PlanRenderer::table($plan));
        }

        $redeemed = $store->redeem($user->id, $tool, $args, $token);

        if ($redeemed['status'] === ConfirmationStore::INVALID) {
            return Response::error('Onay token\'ı geçersiz, süresi dolmuş ya da zaten kullanılmış. Yeniden önizleme alın.');
        }

        if ($redeemed['status'] === ConfirmationStore::MISMATCH) {
            return Response::error('Argümanlar önizlemedekilerle aynı değil (ya da token başka bir araca ait). Önizlemedeki argümanlarla çağırın veya yeniden önizleme alın.');
        }

        if ($plan->fingerprint() !== $redeemed['fingerprint']) {
            return Response::error('Veri değişti: önizlemeden bu yana ilgili satırlar başka yerden güncellenmiş. Hiçbir şey yazılmadı; yeniden önizleme alın.');
        }

        try {
            $batchId = $applier
                ? $applier($user, $plan)
                : app(ChangeWriter::class)->commit($user, $tool, 'apply', $args, $plan->changes);
        } catch (ChangeConflictException $e) {
            return Response::error($e->getMessage().' Hiçbir şey yazılmadı.');
        }

        return Response::text("## UYGULANDI\n\n".count($plan->changes)." satır güncellendi.\n\nbatch_id: `{$batchId}`\n\n"
            ."Geri almak için `revert_change` aracını bu batch_id ile çağırın (o da önizleme + onay ister).\n\n".PlanRenderer::table($plan));
    }
}
