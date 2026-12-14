<?php

declare(strict_types=1);

namespace App\Controllers\Tela;

use App\Services\Acesso\Convites;
use App\Services\Acesso\Sessoes;
use App\Services\Preferencias;
use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Http\Cookies;
use App\Suporte\Idioma\Tradutor;
use App\Suporte\Relogio;
use App\Suporte\Seguranca\Senhas;
use App\Suporte\Visao\Visao;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Página inicial provisória: boas-vindas, as três Nornas no modo escolhido (com troca de modo,
 * língua e fuso gravando nas preferências), "Seus acessos", senha opcional e, para o
 * administrador, os convites. As telas da esteira vêm no AR006-PRJ012.
 */
final class InicioController extends ControladorDeTela
{
    private const AVISOS = ['preferencias', 'senha_definida', 'sessao_renomeada', 'sessao_encerrada', 'outras_encerradas'];

    public function __construct(
        private readonly Visao $visao,
        private readonly Contexto $contexto,
        private readonly Tradutor $tradutor,
        private readonly Preferencias $preferencias,
        private readonly Sessoes $sessoes,
        private readonly Convites $convites,
        private readonly Relogio $relogio,
        private readonly Cookies $cookies,
        private readonly string $nomeCookie,
    ) {
    }

    public function inicio(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $aviso = $requisicao->getQueryParams()['ok'] ?? null;
        return $this->pagina($requisicao, $resposta, ['aviso' => in_array($aviso, self::AVISOS, true) ? $aviso : null]);
    }

    /** @param array<string, mixed> $extras */
    public function pagina(ServerRequestInterface $requisicao, ResponseInterface $resposta, array $extras = []): ResponseInterface
    {
        $idiomas = [];
        foreach ($this->tradutor->idiomasDisponiveis(!$this->visao->producao()) as $codigo) {
            // Cada língua aparece com o próprio nome (dado da língua, não texto de interface).
            $idiomas[$codigo] = (string) ($this->tradutor->meta($codigo)['nome'] ?? $codigo);
        }
        $erro = $extras['erro'] ?? null;
        $administrador = $this->contexto->papel() === 'administrador';
        $convites = $administrador ? $this->convites->listar() : [];
        foreach ($convites as &$convite) {
            $convite['situacao'] = $this->convites->situacao($convite);
        }
        unset($convite);

        return $this->visao->renderizar($resposta, $requisicao, 'conta/inicio', [
            'conta' => $this->contexto->conta,
            'preferencia' => $this->preferencias->obter(),
            'sessoes' => $this->sessoes->listar(),
            'sessaoAtual' => $this->contexto->sessaoId,
            'idiomas' => $idiomas,
            'fusos' => DateTimeZone::listIdentifiers(),
            'administrador' => $administrador,
            'convites' => $convites,
            'conviteNovo' => $extras['conviteNovo'] ?? null,
            'aviso' => $extras['aviso'] ?? null,
            'erro' => $erro instanceof ErroDominio ? $erro->codigo : null,
            'erroParametros' => $erro instanceof ErroDominio ? $erro->parametros : [],
            'erroEm' => $extras['erroEm'] ?? null,
            'minimoSenha' => Senhas::TAMANHO_MINIMO,
            'agora' => $this->relogio->agora(),
            'scripts' => ['assets/js/paginas/inicio.js'],
        ]);
    }

    public function gravarPreferencias(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        try {
            $this->preferencias->gravar(
                $this->campo($requisicao, 'modo_nomes', 20),
                $this->campo($requisicao, 'idioma', 20),
                $this->campo($requisicao, 'fuso', 64),
                !$this->visao->producao(),
            );
        } catch (ErroDominio $erro) {
            return $this->pagina($requisicao, $resposta->withStatus($erro->status), ['erro' => $erro, 'erroEm' => 'preferencias']);
        }
        return $this->ir($resposta, '/?ok=preferencias');
    }

    /** @param array{id: string} $args */
    public function renomearSessao(ServerRequestInterface $requisicao, ResponseInterface $resposta, array $args): ResponseInterface
    {
        try {
            $this->sessoes->renomear((int) $args['id'], $this->campo($requisicao, 'nome', 200));
        } catch (ErroDominio $erro) {
            if ($erro->status === 404) {
                throw $erro;
            }
            return $this->pagina($requisicao, $resposta->withStatus($erro->status), ['erro' => $erro, 'erroEm' => 'acessos']);
        }
        return $this->ir($resposta, '/?ok=sessao_renomeada#acessos');
    }

    /** @param array{id: string} $args */
    public function encerrarSessao(ServerRequestInterface $requisicao, ResponseInterface $resposta, array $args): ResponseInterface
    {
        $id = (int) $args['id'];
        $this->sessoes->encerrar($id);
        if ($id === $this->contexto->sessaoId) {
            return $this->ir($this->cookies->apagar($resposta, $requisicao, $this->nomeCookie), '/entrar?ok=sessao_encerrada');
        }
        return $this->ir($resposta, '/?ok=sessao_encerrada#acessos');
    }

    public function encerrarOutras(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $this->sessoes->encerrarOutras((int) $this->contexto->sessaoId);
        return $this->ir($resposta, '/?ok=outras_encerradas#acessos');
    }
}
