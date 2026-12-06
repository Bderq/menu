<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\TwoStepWrite;
use App\Services\Mcp\ChangeRevertService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive(false)]
class RevertChange extends Tool
{
    use TwoStepWrite;

    protected string $name = 'revert_change';

    protected string $title = 'Değişikliği geri al';

    protected string $description = 'Daha önce uygulanmış bir değişiklik batch\'ini (batch_id) geri alır. İKİ ADIMLI: önce ÖNİZLEME (hangi satırlar eski haline döner), kullanıcı açıkça onaylarsa confirmation_token ile uygulanır. Batch\'ten sonra elle değiştirilmiş satırlar atlanır; zaten geri alınmış batch tekrar geri alınamaz. Silme yok.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'batch_id' => $schema->string()->description('Geri alınacak batch\'in uuid\'si (list_recent_changes ile bulunur).')->required(),
            'confirmation_token' => $schema->string()->description('Önizlemeden dönen token. Yalnızca kullanıcı açıkça onayladıktan sonra verin.'),
        ];
    }

    public function handle(Request $request, ChangeRevertService $service): Response
    {
        $data = $request->validate([
            'batch_id' => ['required', 'string', 'max:64'],
            'confirmation_token' => ['nullable', 'string', 'max:100'],
        ]);

        $args = ['batch_id' => strtolower(trim($data['batch_id']))];

        return $this->twoStep(
            $request, $this->name(), $args,
            fn () => $service->plan($args['batch_id']),
            fn ($user, $plan) => $service->apply($user, $args['batch_id'], $plan),
        );
    }
}
