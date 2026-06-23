<?php

namespace Modules\PixManagement\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\PixManagement\Models\BtgToken;
use Modules\PixManagement\Models\PixTransaction;

class PixController extends Controller
{
    private function btgConfig(): array
    {
        return [
            'client_id'     => env('BTG_CLIENT_ID'),
            'client_secret' => env('BTG_CLIENT_SECRET'),
            'company_id'    => env('BTG_COMPANY_ID'),
            'pix_key'       => env('BTG_PIX_KEY'),
            // Conta de origem para devoluções (agência/conta cadastrada no BTG)
            'refund_branch_code' => env('BTG_REFUND_BRANCH_CODE'),
            'refund_account'     => env('BTG_REFUND_ACCOUNT'),
            'base_url'      => 'https://api.sandbox.empresas.btgpactual.com',
            'token_url'     => 'https://id.sandbox.btgpactual.com/oauth2/token',
        ];
    }

    // ────────────────────────────────────────────────────────────
    // POST /api/v1/pix/generate
    // ────────────────────────────────────────────────────────────
    public function generate(Request $request): JsonResponse
    {
        $request->validate([
            'trip_id'  => 'required|string',
            'amount'   => 'required|numeric|min:0.01',
            'document' => 'nullable|string',
            'name'     => 'required|string',
        ]);

        $tripId   = $request->input('trip_id');
        $amount   = (float) $request->input('amount');
        $document = $request->input('document') ?? '00000000000';
        $name     = $request->input('name');

        try {
            $config      = $this->btgConfig();
            $accessToken = $this->getValidAccessToken($config);
            $charge      = $this->createPixCharge($config, $accessToken, $tripId, $amount, $document, $name);

            $emv  = $charge['pixCopiaECola'] ?? $charge['emv'] ?? '';
            $txid = $charge['txid'] ?? $tripId;

            PixTransaction::updateOrCreate(
                ['trip_id' => $tripId],
                [
                    'txid'   => substr($txid, 0, 35),
                    'emv'    => $emv,
                    'amount' => $amount,
                    'status' => 'pending',
                    'refund_status' => 'none',
                ]
            );

            return response()->json([
                'emv'            => $emv,
                'txid'           => $txid,
                'qr_code_base64' => $charge['qrCode'] ?? null,
            ]);

        } catch (\Exception $e) {
            Log::error('[PixManagement] Erro ao gerar Pix', [
                'trip_id' => $tripId,
                'error'   => $e->getMessage(),
            ]);
            return response()->json(['message' => 'Erro ao gerar Pix: ' . $e->getMessage()], 500);
        }
    }

    // ────────────────────────────────────────────────────────────
    // GET /api/v1/pix/status?trip_id=xxx
    // ────────────────────────────────────────────────────────────
    public function status(Request $request): JsonResponse
    {
        $tripId = $request->query('trip_id');
        if (!$tripId) {
            return response()->json(['message' => 'trip_id é obrigatório'], 422);
        }

        $transaction = PixTransaction::where('trip_id', $tripId)
            ->orderBy('created_at', 'desc')
            ->first();

        return response()->json(['status' => $transaction?->status ?? 'pending']);
    }

    // ────────────────────────────────────────────────────────────
    // POST /api/v1/pix/webhook
    // Agora também salva o endToEndId — necessário para devolução
    // ────────────────────────────────────────────────────────────
    public function webhook(Request $request): JsonResponse
    {
        $payload = $request->all();
        Log::info('[WEBHOOK] Payload completo', $payload);

        $data = $payload['data'] ?? $payload;

        $txid       = $data['txid']       ?? '';
        $status     = $data['status']     ?? '';
        $endToEndId = $data['endToEndId'] ?? $data['e2eId'] ?? '';

        Log::info('[WEBHOOK] Valores extraídos', [
            'txid'       => $txid,
            'status'     => $status,
            'endToEndId' => $endToEndId,
        ]);

        $allTxids = PixTransaction::pluck('txid')->toArray();
        Log::info('[WEBHOOK] Txids no banco', $allTxids);

        $transaction = PixTransaction::where('txid', $txid)->first();
        Log::info('[WEBHOOK] Transação encontrada?', [
            'found' => $transaction ? 'SIM id:'.$transaction->id : 'NÃO'
        ]);

        if (($status === 'CONCLUIDA' || $status === 'PAID') && $txid) {
            if ($transaction) {
                $result = $transaction->update([
                    'status'        => 'paid',
                    'paid_at'       => now(),
                    'end_to_end_id' => $endToEndId,
                ]);
                Log::info('[WEBHOOK] Update resultado', ['result' => $result]);

                \DB::table('trip_requests')
                    ->where('id', $transaction->trip_id)
                    ->update(['payment_status' => 'paid']);

                Log::info('[WEBHOOK] Pagamento confirmado!');
            } else {
                Log::warning('[WEBHOOK] Transação NÃO encontrada para txid: '.$txid);
            }
        } else {
            Log::warning('[WEBHOOK] Condição não atendida', [
                'status_ok' => ($status === 'CONCLUIDA' || $status === 'PAID'),
                'txid_ok'   => !empty($txid),
            ]);
        }

        return response()->json(['message' => 'ok']);
    }

    // ────────────────────────────────────────────────────────────
    // POST /api/v1/pix/refund
    // Solicita devolução do Pix para a conta de origem do pagador.
    // Body: { trip_id }
    // ────────────────────────────────────────────────────────────
    public function refund(Request $request): JsonResponse
    {
        $request->validate([
            'trip_id' => 'required|string',
        ]);

        $tripId = $request->input('trip_id');

        $transaction = PixTransaction::where('trip_id', $tripId)
            ->where('status', 'paid')
            ->first();

        if (!$transaction) {
            return response()->json([
                'message' => 'Nenhum pagamento Pix confirmado encontrado para esta corrida.',
            ], 404);
        }

        if (!$transaction->end_to_end_id) {
            return response()->json([
                'message' => 'endToEndId não disponível. A devolução não pode ser processada automaticamente — registre manualmente no internet banking BTG.',
            ], 422);
        }

        if ($transaction->refund_status === 'requested' || $transaction->refund_status === 'processing') {
            return response()->json(['message' => 'Devolução já está em andamento.'], 409);
        }

        if ($transaction->refund_status === 'done') {
            return response()->json(['message' => 'Esta transação já foi devolvida.'], 409);
        }

        try {
            $config      = $this->btgConfig();
            $accessToken = $this->getValidAccessToken($config);

            $result = $this->createPixRefund($config, $accessToken, $transaction);

            $transaction->update([
                'refund_status' => 'requested',
                'refunded_at'   => now(),
            ]);

            Log::info('[PixManagement] Devolução solicitada', [
                'trip_id' => $tripId,
                'result'  => $result,
            ]);

            return response()->json([
                'message' => 'Devolução solicitada com sucesso. A confirmação depende da aprovação no internet banking BTG.',
                'data'    => $result,
            ]);

        } catch (\Exception $e) {
            Log::error('[PixManagement] Erro ao solicitar devolução', [
                'trip_id' => $tripId,
                'error'   => $e->getMessage(),
            ]);

            $transaction->update(['refund_status' => 'failed']);

            return response()->json([
                'message' => 'Erro ao solicitar devolução: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ────────────────────────────────────────────────────────────
    // Retorna um access_token válido — renova automaticamente
    // ────────────────────────────────────────────────────────────
    private function getValidAccessToken(array $config): string
    {
        $token = BtgToken::latest()->first();

        if (!$token) {
            throw new \RuntimeException(
                'BTG não configurado. Acesse /admin/pix/status e conecte sua conta BTG.'
            );
        }

        if ($token->isAccessTokenValid()) {
            return $token->access_token;
        }

        if (!$token->isRefreshTokenValid()) {
            throw new \RuntimeException(
                'Conexão BTG expirada. Acesse /admin/pix/status e reconecte.'
            );
        }

        return $this->refreshAccessToken($token, $config);
    }

    private function refreshAccessToken(BtgToken $token, array $config): string
    {
        $credentials = base64_encode($config['client_id'] . ':' . $config['client_secret']);

        $ch = curl_init($config['token_url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'grant_type'    => 'refresh_token',
                'refresh_token' => $token->refresh_token,
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'Authorization: Basic ' . $credentials,
            ],
            CURLOPT_SSL_VERIFYPEER => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new \RuntimeException('Falha ao renovar token BTG: ' . $response);
        }

        $data = json_decode($response, true);
        $token->update([
            'access_token'       => $data['access_token'],
            'refresh_token'      => $data['refresh_token'] ?? $token->refresh_token,
            'expires_at'         => now()->addSeconds($data['expires_in'] ?? 3600),
            'refresh_expires_at' => now()->addSeconds($data['refresh_expires_in'] ?? (90 * 24 * 3600)),
        ]);

        return $data['access_token'];
    }

    // ────────────────────────────────────────────────────────────
    // Cria o QR Code Pix no BTG
    // ────────────────────────────────────────────────────────────
    private function createPixCharge(array $config, string $token, string $tripId, float $amount, string $document, string $name): array
    {
        $payload = json_encode([
            'pixKey'    => $config['pix_key'],
            'expiresIn' => 600,
            'amount'    => [
                'original'                 => number_format($amount, 2, '.', ''),
                'allowCustomerChangeValue' => false,
            ],
            'displayText' => 'Pagamento de corrida #' . substr($tripId, 0, 8),
            'payer'       => [
                'name'  => $name,
                'taxId' => $document,
            ],
        ]);

        $url = $config['base_url'] . '/v1/companies/' . $config['company_id'] . '/pix-cash-in/instant-collections';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_SSL_VERIFYPEER => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        Log::info('[BTG] createPixCharge response', [
            'httpCode' => $httpCode,
            'response' => $response,
        ]);

        if ($httpCode !== 200 && $httpCode !== 201) {
            throw new \RuntimeException('Erro BTG ao criar cobrança Pix: ' . $response);
        }

        return json_decode($response, true);
    }

    // ────────────────────────────────────────────────────────────
    // Cria uma iniciação de devolução (PIX_REFUND) no BTG
    //
    // Doc: https://developers.empresas.btgpactual.com/docs/iniciar-um-pagamento
    // A devolução exige originalEndToEndId do Pix recebido.
    // IMPORTANTE: a iniciação precisa ser APROVADA manualmente
    // no internet banking / app BTG pelo responsável da conta.
    // ────────────────────────────────────────────────────────────
    private function createPixRefund(array $config, string $token, PixTransaction $transaction): array
    {
        $payload = json_encode([
            'items' => [
                [
                    'type'       => 'PIX_REFUND',
                    'amount'     => (float) $transaction->amount,
                    'paymentDate' => now()->format('Y-m-d'),
                    'debitParty' => [
                        'branchCode' => $config['refund_branch_code'],
                        'number'     => $config['refund_account'],
                    ],
                    'detail' => [
                        'originalEndToEndId' => $transaction->end_to_end_id,
                    ],
                    'tags' => [
                        'tripId' => $transaction->trip_id,
                        'reason' => 'ride_cancelled',
                    ],
                ],
            ],
        ]);

        $url = $config['base_url'] . '/v1/companies/' . $config['company_id'] . '/payments/initiation';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_SSL_VERIFYPEER => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        Log::info('[BTG] createPixRefund response', [
            'httpCode' => $httpCode,
            'response' => $response,
            'payload'  => $payload,
        ]);

        if ($httpCode !== 200 && $httpCode !== 201) {
            throw new \RuntimeException('Erro BTG ao solicitar devolução: ' . $response);
        }

        return json_decode($response, true);
    }
}
