<?php

declare(strict_types=1);

namespace App\Controllers\Tela;

use App\Services\Acesso\Convites;
use App\Services\Emails;
use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Administrador: gerar convites (o link aparece uma vez só, logo depois de gerado). */
final class AdminController extends ControladorDeTela
{
    public function __construct(
        private readonly Contexto $contexto,
        private readonly Convites $convites,
        private readonly Emails $emails,
        private readonly InicioController $inicio,
        private readonly string $urlBase,
    ) {
    }

    public function gerarConvite(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $email = trim($this->campo($requisicao, 'email', 190));
        $dias = (int) ($this->campo($requisicao, 'dias', 3) ?: Convites::DIAS_PADRAO);
        try {
            $convite = $this->convites->gerar($this->contexto->contaId, $email === '' ? null : $email, $dias);
        } catch (ErroDominio $erro) {
            return $this->inicio->pagina($requisicao, $resposta->withStatus($erro->status), ['erro' => $erro, 'erroEm' => 'convites']);
        }
        if ($email !== '') {
            $this->emails->convite($email, $convite['token'], $convite['valido_ate'], (string) ($this->contexto->conta['nome'] ?? ''));
        }
        return $this->inicio->pagina($requisicao, $resposta->withStatus(201), [
            'conviteNovo' => [
                'link' => $this->urlBase . '/convite/' . rawurlencode($convite['token']),
                'email' => $email,
                'valido_ate' => $convite['valido_ate'],
            ],
        ]);
    }
}
