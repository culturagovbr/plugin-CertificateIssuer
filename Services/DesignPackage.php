<?php

namespace CertificateIssuer\Services;

/**
 * Design lido de um zip: o design.json e os caminhos das imagens extraídas numa pasta temporária.
 */
class DesignPackage
{
    /**
     * @param array $design Conteúdo do design.json.
     * @param ?string $background Caminho da arte de fundo extraída, ou null.
     * @param array $images Caminho de cada imagem extraída, pelo nome dela no zip.
     */
    public function __construct(
        public readonly array $design,
        public readonly ?string $background,
        public readonly array $images,
        private readonly string $dir,
    ) {
    }

    /** Apaga a pasta temporária com o que restou das imagens. */
    public function cleanup(): void
    {
        DesignArchive::removeDir($this->dir);
    }
}
