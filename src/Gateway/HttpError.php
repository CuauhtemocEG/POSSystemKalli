<?php
namespace POS\Gateway;

/** Error HTTP controlado: el gateway lo convierte en una respuesta application/problem+json. */
final class HttpError extends \RuntimeException
{
    public int $status;
    public string $errorCode;
    public array $headers;
    public array $extra;

    public function __construct(int $status, string $errorCode, string $detail, array $headers = [], array $extra = [])
    {
        parent::__construct($detail);
        $this->status = $status;
        $this->errorCode = $errorCode;
        $this->headers = $headers;
        $this->extra = $extra;
    }
}
