<?php
class HttpError extends RuntimeException {
  public array $extra;
  public function __construct(public int $status, string $msg, array $extra = []) { parent::__construct($msg); $this->extra = $extra; }
}
