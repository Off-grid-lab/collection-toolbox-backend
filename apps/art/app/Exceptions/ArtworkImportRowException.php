<?php

namespace Metafori\Art\Exceptions;

use Metafori\Art\Support\TranslatableMessage;
use RuntimeException;

class ArtworkImportRowException extends RuntimeException
{
    public function __construct(
        public readonly TranslatableMessage $translatableMessage,
        public readonly ?int $artworkId = null,
    ) {
        parent::__construct((string) $translatableMessage);
    }
}
