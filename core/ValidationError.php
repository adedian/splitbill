<?php
class ValidationError extends HttpError {
  public function __construct(string $msg, array $fields = []) { parent::__construct(422, $msg, ['fields' => $fields]); }
}
