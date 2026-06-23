<?php

namespace Modules\PixManagement\Http\Controllers\Web;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\PixManagement\Models\BtgToken;

class BtgAuthController extends Controller
{
    private function config(): array
    {
        return [
            'client_id'     => env('BTG_CLIENT_ID'),
            'client_secret' => env('BTG_CLIENT_SECRET'),
            'redirect_uri'  => env('BTG_REDIRECT_URI', url('/admin/pix/btg/callback')),
            'auth_url'      => 'https://id.sandbox.btgpactual.com/oauth2/authorize',
            'token_url'     => 'https://id.sandbox.btgpactual.com/oauth2/token',
        ];
    }

    public function connect()
    {
        $config = $this->config();

        Log::info('[BTG Connect] redirect_uri sendo enviada: ' . $config['redirect_uri']);

        // Escopos:
        // - openid: obrigatório, perfil do usuário
        // - pix-cash-in / pix-cash-in.readonly: gerar e consultar cobranças Pix
        // - payments: necessário para criar a iniciação de devolução (PIX_REFUND)
        $params = http_build_query([
            'client_id'     => $config['client_id'],
            'response_type' => 'code',
            'redirect_uri'  => $config['redirect_uri'],
            'scope'         => 'openid empresas.btgpactual.com/pix-cash-in empresas.btgpactual.com/pix-cash-in.readonly empresas.btgpactual.com/payments',
            'prompt'        => 'login',
        ]);

        return redirect($config['auth_url'] . '?' . $params);
    }

    public function callback(Request $request)
    {
        $code = $request->query('code');

        if (!$code) {
            return redirect()->route('admin.pix.status')
                ->with('error', 'Autorização negada pelo BTG.');
        }

        try {
            $config = $this->config();
            $tokens = $this->exchangeCodeForTokens($config, $code);
            $this->saveTokens($tokens);
            return redirect()->route('admin.pix.status')
                ->with('success', 'BTG conectado com sucesso!');
        } catch (\Exception $e) {
            return redirect()->route('admin.pix.status')
                ->with('error', 'Erro ao conectar: ' . $e->getMessage());
        }
    }

    private function exchangeCodeForTokens(array $config, string $code): array
    {
        $credentials = base64_encode($config['client_id'] . ':' . $config['client_secret']);

        $ch = curl_init($config['token_url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'grant_type'   => 'authorization_code',
                'code'         => $code,
                'redirect_uri' => $config['redirect_uri'],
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
            throw new \RuntimeException('BTG retornou erro ' . $httpCode . ': ' . $response);
        }

        $data = json_decode($response, true);
        if (empty($data['access_token'])) {
            throw new \RuntimeException('Resposta inválida do BTG: ' . $response);
        }
        return $data;
    }

    private function saveTokens(array $data): void
    {
        BtgToken::truncate();
        BtgToken::create([
            'access_token'       => $data['access_token'],
            'refresh_token'      => $data['refresh_token'],
            'expires_at'         => now()->addSeconds($data['expires_in'] ?? 3600),
            'refresh_expires_at' => now()->addSeconds($data['refresh_expires_in'] ?? (90 * 24 * 3600)),
        ]);
    }
}
