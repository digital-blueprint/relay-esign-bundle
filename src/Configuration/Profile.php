<?php

declare(strict_types=1);

namespace Dbp\Relay\EsignBundle\Configuration;

abstract class Profile
{
    public function __construct(private array $config = [])
    {
    }

    public function getName(): string
    {
        return $this->config['name'];
    }

    public function getRole(): ?string
    {
        return $this->config['role'] ?? null;
    }

    public function getProfileId(): string
    {
        return $this->config['profile_id'];
    }

    public function getAllowManualPositioning(): bool
    {
        return $this->config['allow_manual_positioning'];
    }

    public function getAllowAnnotations(): bool
    {
        return $this->config['allow_annotations'];
    }

    public function getMaximumAnnotationLength(): int
    {
        if (array_key_exists('max_annotation_length', $this->config)) {
            return $this->config['max_annotation_length'];
        }

        return -1; // any negative value indicates that the value is not set
    }

    abstract public function getIncludeUsername(): bool;

    abstract public function getTitleInline(): bool;

    public function getLanguage(): string
    {
        return $this->config['language'];
    }

    public function getHideFromListing(): bool
    {
        return $this->config['hide_from_listing'] ?? false;
    }

    public function getInvisible(): bool
    {
        if (array_key_exists('invisible', $this->config)) {
            return $this->config['invisible'];
        }

        return false;
    }

    public function getUserText(): ?UserTextConfig
    {
        if (array_key_exists('user_text', $this->config)) {
            return new UserTextConfig($this->config['user_text']);
        }

        return null;
    }

    public function getSystemText(): ?SystemTextConfig
    {
        if (array_key_exists('system_text', $this->config)) {
            return new SystemTextConfig($this->config['system_text']);
        }

        return null;
    }
}
