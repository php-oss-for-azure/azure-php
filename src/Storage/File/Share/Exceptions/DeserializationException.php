<?php

declare(strict_types=1);

namespace AzureOss\Storage\File\Share\Exceptions;

/**
 * Indicates that an Azure Files response could not be deserialized.
 */
final class DeserializationException extends \RuntimeException {}
