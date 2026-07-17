<?php

namespace App\Enums;

/**
 * Provenance of an AI-enrichable field (calories, description). A `Manual` value
 * is authored by a human and must never be overwritten by an AI job (Phase 10).
 */
enum ContentSource: string
{
    case Ai = 'ai';
    case Manual = 'manual';
}
