<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BTG Pactual - Status Integração</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">🏦 Integração BTG Pactual - Pix</h5>
                </div>
                <div class="card-body text-center p-4">

                    @if(session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger">{{ session('error') }}</div>
                    @endif

                    @if($status === 'connected')
                        <span class="badge bg-success fs-6 px-4 py-2 mb-3">✅ Conectado</span>
                        <p class="text-muted">Sistema pronto para gerar cobranças Pix.</p>
                    @elseif($status === 'expiring_soon')
                        <span class="badge bg-warning text-dark fs-6 px-4 py-2 mb-3">⚠️ Expirando em {{ $daysRemaining }} dias</span>
                        <p class="text-muted">Reconecte para evitar interrupções.</p>
                    @elseif($status === 'expired')
                        <span class="badge bg-danger fs-6 px-4 py-2 mb-3">❌ Expirado</span>
                        <p class="text-muted">Reconecte para reativar os pagamentos Pix.</p>
                    @else
                        <span class="badge bg-secondary fs-6 px-4 py-2 mb-3">🔌 Não conectado</span>
                        <p class="text-muted">Conecte sua conta BTG para habilitar pagamentos via Pix.</p>
                    @endif

                    @if($token)
                        <table class="table table-sm text-start mt-3">
                            <tr>
                                <td class="fw-bold">Validade:</td>
                                <td>{{ $refreshExpiresAt?->format('d/m/Y H:i') }} ({{ $daysRemaining }} dias)</td>
                            </tr>
                            <tr>
                                <td class="fw-bold">Atualizado em:</td>
                                <td>{{ $token->updated_at->format('d/m/Y H:i') }}</td>
                            </tr>
                        </table>
                    @endif

                    <a href="{{ route('admin.pix.btg.connect') }}"
                       class="btn btn-success btn-lg px-5 mt-3"
                       onclick="return confirm('Você será redirecionado para o login do BTG. Continuar?')">
                        🏦 {{ $status === 'disconnected' ? 'Conectar BTG' : 'Reconectar BTG' }}
                    </a>

                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
