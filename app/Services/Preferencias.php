<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Contas;
use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Validar;
use App\Suporte\Banco\Transacao;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Idioma\Titulos;
use App\Suporte\Idioma\Tradutor;
use App\Suporte\Relogio;
use DateTimeZone;

/**
 * Preferências da conta: modo dos nomes, língua e fuso (página provisória) e as que a API
 * expõe (ver_preferencias, editar_preferencias). As telas completas são do AR006-PRJ012.
 * "Ajudar a melhorar" e as demais escolhas de privacidade ficam só nas telas.
 */
final class Preferencias
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Contas $contas,
        private readonly Tradutor $tradutor,
        private readonly Relogio $relogio,
        private readonly Auditoria $auditoria,
        private readonly Transacao $transacao,
    ) {
    }

    public const NOTACOES = ['fragmentado', 'unico', 'nenhum'];
    public const MODOS_ESCURO = ['sistema', 'claro', 'escuro'];
    private const CAMPOS_API = ['notacao_codigo', 'modo_nomes', 'fila_curta_qtd', 'modo_escuro', 'reduzir_animacoes', 'celebracao', 'idioma', 'fuso_horario'];

    /** ver_preferencias @return array<string, mixed> */
    public function paraApi(): array
    {
        $p = $this->obter();
        $conta = $this->contas->porId($this->daConta->contaId()) ?? throw new ErroDominio('nao_autenticado', 401);
        return [
            'notacao_codigo' => (string) $p['notacao_codigo'],
            'modo_nomes' => (string) $p['modo_nomes'],
            'fila_curta_qtd' => (int) $p['fila_curta_qtd'],
            'modo_escuro' => (string) $p['modo_escuro'],
            'reduzir_animacoes' => (bool) $p['reduzir_animacoes'],
            'celebracao' => (bool) $p['celebracao'],
            'idioma' => (string) $conta['idioma'],
            'fuso_horario' => (string) $conta['fuso_horario'],
        ];
    }

    /**
     * editar_preferencias: só os campos enviados mudam.
     * @param array<string, mixed> $dados
     * @return array{preferencias: array<string, mixed>, auditoria_id: int|null, avisos: list<array<string, mixed>>}
     */
    public function editar(array $dados): array
    {
        Validar::soCampos($dados, self::CAMPOS_API);
        $antes = $this->paraApi();
        $preferencia = [];
        if (array_key_exists('notacao_codigo', $dados)) {
            $preferencia['notacao_codigo'] = Validar::opcao($dados['notacao_codigo'], 'notacao_codigo', self::NOTACOES);
        }
        if (array_key_exists('modo_nomes', $dados)) {
            $preferencia['modo_nomes'] = Validar::opcao($dados['modo_nomes'], 'modo_nomes', Titulos::MODOS);
        }
        if (array_key_exists('fila_curta_qtd', $dados)) {
            $preferencia['fila_curta_qtd'] = Validar::faixa($dados['fila_curta_qtd'], 'fila_curta_qtd', 1, 50);
        }
        if (array_key_exists('modo_escuro', $dados)) {
            $preferencia['modo_escuro'] = Validar::opcao($dados['modo_escuro'], 'modo_escuro', self::MODOS_ESCURO);
        }
        foreach (['reduzir_animacoes', 'celebracao'] as $campo) {
            if (array_key_exists($campo, $dados)) {
                $preferencia[$campo] = Validar::booleano($dados[$campo], $campo) ? 1 : 0;
            }
        }
        $idioma = array_key_exists('idioma', $dados) ? $dados['idioma'] : $antes['idioma'];
        $fuso = array_key_exists('fuso_horario', $dados) ? $dados['fuso_horario'] : $antes['fuso_horario'];
        if (!is_string($idioma) || !$this->tradutor->disponivel($idioma, false)) {
            throw new ErroDominio('idioma_indisponivel', 422, [], ['campo' => 'idioma']);
        }
        if (!is_string($fuso) || !in_array($fuso, DateTimeZone::listIdentifiers(), true)) {
            throw new ErroDominio('fuso_invalido', 422, [], ['campo' => 'fuso_horario']);
        }
        $auditoriaId = $this->transacao->executar(function () use ($preferencia, $idioma, $fuso, $antes, $dados): ?int {
            if ($preferencia !== []) {
                $this->daConta->atualizar('preferencia', [], $preferencia + ['atualizado_em' => Datas::paraBanco($this->relogio->agora())]);
            }
            if ($idioma !== $antes['idioma'] || $fuso !== $antes['fuso_horario']) {
                $this->contas->definirIdiomaEFuso($this->daConta->contaId(), $idioma, $fuso);
            }
            $depois = $this->paraApi();
            if ($depois === $antes) {
                return null;
            }
            return $this->auditoria->registrar('preferencia', $this->daConta->contaId(), 'editar', $antes, $depois);
        });
        return ['preferencias' => $this->paraApi(), 'auditoria_id' => $auditoriaId, 'avisos' => $auditoriaId === null ? [['codigo' => 'nada_mudou']] : []];
    }

    /** @return array{ajudar_melhorar: bool} */
    public function privacidade(): array
    {
        return ['ajudar_melhorar' => (bool) $this->obter()['ajudar_melhorar']];
    }

    /**
     * "Ajudar a melhorar": desligada, nenhum evento de uso da pessoa é gravado.
     * @param array<string, mixed> $dados
     * @return array{privacidade: array{ajudar_melhorar: bool}, auditoria_id: int|null, avisos: list<array<string, mixed>>}
     */
    public function editarPrivacidade(array $dados): array
    {
        Validar::soCampos($dados, ['ajudar_melhorar']);
        $novo = ['ajudar_melhorar' => Validar::booleano($dados['ajudar_melhorar'] ?? null, 'ajudar_melhorar')];
        $auditoriaId = $this->transacao->executar(function () use ($novo): ?int {
            $antes = $this->privacidade();
            if ($antes === $novo) {
                return null;
            }
            $this->daConta->atualizar('preferencia', [], [
                'ajudar_melhorar' => $novo['ajudar_melhorar'] ? 1 : 0,
                'atualizado_em' => Datas::paraBanco($this->relogio->agora()),
            ]);
            return $this->auditoria->registrar('preferencia', $this->daConta->contaId(), 'editar', $antes, $novo);
        });
        return ['privacidade' => $novo, 'auditoria_id' => $auditoriaId, 'avisos' => $auditoriaId === null ? [['codigo' => 'nada_mudou']] : []];
    }

    /** @return array<string, mixed> */
    public function obter(): array
    {
        return $this->daConta->obter('preferencia', []);
    }

    public function gravar(string $modoNomes, string $idioma, string $fuso, bool $permitirTeste = false): void
    {
        if (!Titulos::modoValido($modoNomes)) {
            throw new ErroDominio('requisicao_invalida', 422);
        }
        if (!$this->tradutor->disponivel($idioma, $permitirTeste)) {
            throw new ErroDominio('idioma_indisponivel', 422);
        }
        if (!in_array($fuso, DateTimeZone::listIdentifiers(), true)) {
            throw new ErroDominio('fuso_invalido', 422);
        }
        $this->daConta->atualizar('preferencia', [], [
            'modo_nomes' => $modoNomes,
            'atualizado_em' => Datas::paraBanco($this->relogio->agora()),
        ]);
        $this->contas->definirIdiomaEFuso($this->daConta->contaId(), $idioma, $fuso);
    }
}
