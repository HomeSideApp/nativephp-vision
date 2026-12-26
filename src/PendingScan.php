<?php

namespace HomeSide\Vision;

/**
 * Fluent builder for a live barcode/QR scan session.
 *
 *     Vision::scan()
 *         ->formats(['qr', 'ean13'])
 *         ->continuous()
 *         ->torch()
 *         ->prompt('Scan the product barcode')
 *         ->id('scan-1')
 *         ->start();
 *
 * Forgetting start() still dispatches on destruction, mirroring the other
 * NativePHP pending builders.
 */
class PendingScan
{
    /** @var list<string> */
    protected array $formats = ['all'];

    protected bool $continuous = false;

    protected bool $torch = false;

    protected ?string $prompt = null;

    protected ?string $id = null;

    protected bool $started = false;

    public function __construct(protected VisionBridge $bridge) {}

    /**
     * Barcode formats to recognize (canonical tokens).
     *
     * @param  array<int, mixed>  $formats
     */
    public function formats(array $formats): self
    {
        try {
            $this->formats = $this->bridge->validateFormats($formats);
        } catch (\Throwable $e) {
            // Mark as started so the destructor never dispatches a scan with
            // options the caller explicitly rejected.
            $this->started = true;

            throw $e;
        }

        return $this;
    }

    /**
     * Keep scanning multiple codes without closing (default: true when called).
     */
    public function continuous(bool $continuous = true): self
    {
        $this->continuous = $continuous;

        return $this;
    }

    /**
     * Turn the torch on/off while scanning (default: true when called).
     */
    public function torch(bool $torch = true): self
    {
        $this->torch = $torch;

        return $this;
    }

    /**
     * Optional prompt text shown on the scanner screen.
     */
    public function prompt(?string $prompt): self
    {
        $this->prompt = $prompt;

        return $this;
    }

    /**
     * Correlation id echoed back in events (generated when null).
     */
    public function id(?string $id): self
    {
        $this->id = $id;

        return $this;
    }

    /**
     * Correlation id for this scan, generating one when not supplied.
     */
    public function getId(): string
    {
        if ($this->id === null) {
            $this->id = $this->bridge->generateId();
        }

        return $this->id;
    }

    /**
     * Dispatch Vision.Scan once.
     */
    public function start(): bool
    {
        if ($this->started) {
            return false;
        }

        $this->started = true;

        $payload = [
            'id' => $this->getId(),
            'formats' => $this->formats,
            'continuous' => $this->continuous,
            'torch' => $this->torch,
        ];

        if ($this->prompt !== null) {
            $payload['prompt'] = $this->prompt;
        }

        return $this->bridge->dispatch('Vision.Scan', $payload);
    }

    /**
     * Auto-start when the builder goes out of scope without start().
     */
    public function __destruct()
    {
        if (! $this->started) {
            $this->start();
        }
    }
}
