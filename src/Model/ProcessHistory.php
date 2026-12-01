<?php

declare(strict_types=1);

/*
 * This file is part of the CleverAge/ProcessBundle package.
 *
 * Copyright (c) Clever-Age
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace CleverAge\ProcessBundle\Model;

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;

/**
 * Logs information about a process.
 *
 * @final since 5.4
 */
class ProcessHistory implements \Stringable
{
    final public const string STATE_STARTED = 'started';

    final public const string STATE_SUCCESS = 'success';

    final public const string STATE_FAILED = 'failed';

    final public const string STATE_STOPPED = 'stopped';

    protected float $id;

    protected string $processCode;

    protected ?\DateTimeInterface $startDate;

    protected ?\DateTimeInterface $endDate = null;

    protected string $state = self::STATE_STARTED;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        ProcessConfiguration $processConfiguration,
        protected array $context = [],
    ) {
        $this->id = microtime(true);
        $this->processCode = $processConfiguration->getCode();
        $this->startDate = new \DateTime();
    }

    public function __toString(): string
    {
        $reference = $this->getProcessCode().'['.$this->getState().']';
        $time = $this->getStartDate()
            ->format(\DateTimeInterface::ATOM);

        return $reference.': '.$time;
    }

    public function getId(): float
    {
        return $this->id;
    }

    public function getProcessCode(): string
    {
        return $this->processCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    public function getStartDate(): \DateTimeInterface
    {
        return $this->startDate;
    }

    public function getEndDate(): ?\DateTimeInterface
    {
        return $this->endDate;
    }

    public function getState(): string
    {
        return $this->state;
    }

    /**
     * Set the process as failed.
     */
    public function setFailed(): void
    {
        $this->endDate = new \DateTime();
        $this->state = self::STATE_FAILED;
    }

    /**
     * Set the process as stopped on purpose (e.g. by the StopTask): it is not a failure.
     */
    public function setStopped(): void
    {
        $this->endDate = new \DateTime();
        $this->state = self::STATE_STOPPED;
    }

    /**
     * Set the process as succeded.
     */
    public function setSuccess(): void
    {
        $this->endDate = new \DateTime();
        $this->state = self::STATE_SUCCESS;
    }

    /**
     * Is true when the process is running.
     */
    public function isStarted(): bool
    {
        return self::STATE_STARTED === $this->state;
    }

    public function isFailed(): bool
    {
        return self::STATE_FAILED === $this->state;
    }

    public function isStopped(): bool
    {
        return self::STATE_STOPPED === $this->state;
    }

    /**
     * Get process duration in seconds.
     */
    public function getDuration(): ?int
    {
        if ($this->getEndDate() instanceof \DateTimeInterface) {
            return $this->getEndDate()
                ->getTimestamp() - $this->getStartDate()
                ->getTimestamp();
        }

        return null;
    }
}
