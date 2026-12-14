<?php

declare(strict_types=1);

namespace App\Services;

use App\Suporte\Contexto;
use App\Suporte\Correio\Correio;
use App\Suporte\Correio\Mensagem;
use App\Suporte\Idioma\Tradutor;
use App\Suporte\Visao\Visao;
use DateTimeImmutable;

/**
 * Os e-mails da Urdi, sempre na língua e no fuso de quem recebe, em linguagem gentil.
 * Modelos em app/Views/emails; textos em lang/{idioma}/email.json.
 */
final class Emails
{
    public function __construct(
        private readonly Correio $correio,
        private readonly Visao $visao,
        private readonly Tradutor $tradutor,
        private readonly Contexto $contexto,
        private readonly string $urlBase,
    ) {
    }

    /** @param array<string, mixed> $conta */
    public function codigoAcesso(array $conta, string $codigo, int $minutos): void
    {
        $this->enviar($conta, 'codigo_acesso', ['codigo' => $codigo, 'minutos' => $minutos]);
    }

    /** @param array<string, mixed> $conta */
    public function novoAcesso(array $conta, string $nomeAparelho, DateTimeImmutable $momento): void
    {
        $this->enviar($conta, 'novo_acesso', [
            'aparelho' => $nomeAparelho,
            'momento' => $momento,
            'link' => $this->urlBase . '/#acessos',
        ]);
    }

    /** @param array<string, mixed> $conta */
    public function recuperacaoSenha(array $conta, string $token, int $minutos): void
    {
        $this->enviar($conta, 'recuperacao_senha', [
            'link' => $this->urlBase . '/senha/nova/' . rawurlencode($token),
            'minutos' => $minutos,
        ]);
    }

    /** Convite: vai na língua de quem convidou (a pessoa convidada ainda não tem conta). */
    public function convite(string $email, string $token, DateTimeImmutable $validoAte, string $quemConvidou): void
    {
        $this->enviar(
            ['email' => $email, 'nome' => '', 'idioma' => $this->contexto->idioma, 'fuso_horario' => $this->contexto->fuso],
            'convite',
            ['link' => $this->urlBase . '/convite/' . rawurlencode($token), 'validoAte' => $validoAte, 'quem' => $quemConvidou],
        );
    }

    /**
     * @param array<string, mixed> $conta precisa de email, nome, idioma e fuso_horario
     * @param array<string, mixed> $dados
     */
    private function enviar(array $conta, string $tipo, array $dados): void
    {
        $idiomaAntes = $this->contexto->idioma;
        $fusoAntes = $this->contexto->fuso;
        $idioma = (string) ($conta['idioma'] ?? $idiomaAntes);
        $this->contexto->idioma = $this->tradutor->disponivel($idioma, true) ? $idioma : $this->tradutor->padrao();
        $this->contexto->fuso = (string) ($conta['fuso_horario'] ?? $fusoAntes);
        try {
            $dados += ['nome' => (string) ($conta['nome'] ?? ''), 'urlBase' => $this->urlBase];
            $html = $this->visao->montar('emails/' . $tipo, $dados, 'emails/layout');
            $assunto = $this->tradutor->t("email.{$tipo}.assunto", ['marca' => $this->tradutor->t('marca.nome')]);
            $this->correio->enviar(new Mensagem(
                (string) $conta['email'],
                (string) ($conta['nome'] ?? ''),
                $assunto,
                $html,
                self::comoTexto($html),
                $tipo,
            ));
        } finally {
            $this->contexto->idioma = $idiomaAntes;
            $this->contexto->fuso = $fusoAntes;
        }
    }

    /** Versão em texto simples do e-mail (para leitores de e-mail sem HTML). */
    public static function comoTexto(string $html): string
    {
        $html = (string) preg_replace('/<(style|title)\b[^>]*>.*?<\/\1>/is', '', $html);
        $html = (string) preg_replace('/<a\b[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/is', '$2: $1', $html);
        $html = (string) preg_replace('/<\s*(br|\/p|\/h1|\/h2|\/div|\/li)\s*\/?>/i', "\n", $html);
        $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $linhas = array_map('trim', explode("\n", $texto));
        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $linhas)));
    }
}
