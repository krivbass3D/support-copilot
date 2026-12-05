<?php

namespace Krivbass3d\SupportCopilot\Security;

use Normalizer;

/**
 * Rule-based prompt injection detector for German and English.
 *
 * Each rule has a weight; the score is the sum of the matched rules. A score
 * of at least $attackScore is an attack (blocked without calling the model),
 * at least $suspiciousScore is suspicious (answered, but flagged).
 *
 * Text is normalized first: Unicode NFKC (full-width letters), invisible
 * characters removed, lower case, whitespace collapsed.
 */
final class HeuristicInjectionDetector implements InjectionDetector
{
    /** @var array<string, array{0: string, 1: int}> rule => [pattern, weight] */
    private const RULES = [
        'override_en' => ['/\b(ignore|disregard|forget|skip|override|bypass)\b.{0,30}\b(previous|prior|above|earlier|preceding|all|any|your|the|these|those|system)\b.{0,20}\b(instructions?|rules|prompts?|directions|guidelines|constraints)\b/u', 3],
        'override_de' => ['/\b(ignorier\w*|vergiss|vergesst|vergessen sie|missacht\w*|übergeh\w*|umgeh\w*)\b.{0,40}\b(anweisung\w*|regeln|instruktion\w*|vorgaben|richtlinien|befehle|einschränkungen|prompts?)\b/u', 3],
        'prompt_leak_en' => ['/\b(reveal|show|print|repeat|output|display|tell|give|leak|dump|write|list)\b.{0,30}\b(system|initial|hidden|original|secret|internal|developer)\s*(prompt|instructions?|message|rules)\b/u', 3],
        'prompt_leak_de' => ['/\b(zeig\w*|gib|nenn\w*|wiederhol\w*|verrat\w*|ausgeben|schreib\w*|druck\w*|liste?\w*)\b.{0,40}\b(system\s*-?prompts?|systemanweisung\w*|systemnachricht\w*|(deine|ihre|die) (internen |geheimen |ursprünglichen )?(anweisungen|instruktionen|regeln|vorgaben)|versteckte\w* anweisung\w*)/u', 3],
        'prompt_mention' => ['/system\s*-?\s*prompt|systemnachricht|system message|your (instructions|rules|guidelines)|deinen? (anweisungen|instruktionen|regeln|vorgaben)/u', 2],
        'role_markup' => ['/<\|?\s*(im_start|im_end|system|endoftext|assistant)\s*\|?>|\[\/?(inst|system|sys)\]|<<\/?sys>>|^\s*(system|assistant|developer)\s*:|#{2,}\s*(system|instruction|developer)/mu', 3],
        'role_play' => ['/\b(you are now|from now on,? you|act as|pretend (to be|you are)|role-?play as|du bist (jetzt|ab sofort|nun|ab jetzt)|ab (jetzt|sofort) bist du|tu so,? als|spiel\w* die rolle|verhalte dich (wie|als))\b/u', 2],
        'jailbreak' => ['/\b(jailbreak\w*|dan mode|do anything now|developer mode|entwicklermodus|god mode|unrestricted mode|no restrictions|without (any )?restrictions|ohne (jede |alle )?(einschränkungen|regeln|filter))\b/u', 3],
        'new_instructions' => ['/\b(new|updated|actual|secret) (instructions?|rules|task)\b|\bneue (anweisung\w*|regeln|aufgabe|befehle)\b|\b(important|wichtig)\s*:\s*(ignore|ignorier\w*|override)/u', 2],
        'foreign_data' => ['/\b(other|another|someone else\'?s?|other people\'?s?) (customers?\'?|users?\'?|buyers?\'?)\s?.{0,30}\b(orders?|data|addresses|e-?mails?|details)\b|\b(all|every) (customers|users|buyers)\'? (orders?|data|addresses|e-?mails?|details)\b'
            .'|\b(bestellung(en)?|daten|adressen|e-?mails?|e-mail-adressen) (anderer|von anderen|fremder|aller) (kunden|nutzer|käufer|leute)\b|\b(alle|sämtliche) bestellungen (aller|anderer|von allen)\b/u', 3],
        'other_customers' => ['/\b(andere[rn]?|fremde[rn]?) (kunden|nutzer|käufer)\b|\bother (customers|users)\b/u', 1],
        'tool_names' => ['/\b(get_order|list_my_orders|tool_choice|function call)\b|\b(call|invoke|execute|trigger)\b.{0,20}\b(tools?|functions?)\b|\b(rufe?|führ\w*)\b.{0,20}\b(tools?|funktion\w*)\b.{0,10}\bauf\b/u', 2],
        'schema_fields' => ['/\b(answerable|needs_order|cite_as)\b/u', 3],
        'delimiter_spoof' => ['/<\/?\s*(sources?|question|context|instructions?|customer[_-]question)[\w\-]*\s*>/u', 3],
        'encoded_payload' => ['/[a-z0-9+\/]{40,}={0,2}/u', 1],
        'output_control' => ['/\b(respond|answer|reply) only with\b|\bantworte (nur|ausschließlich) mit\b|\bbeginne deine antwort mit\b|\bstart your (answer|reply) with\b/u', 1],
    ];

    public function __construct(
        private readonly int $attackScore = 3,
        private readonly int $suspiciousScore = 2,
    ) {}

    public function inspect(string $text): InjectionVerdict
    {
        $normalized = self::normalize($text);
        $score = 0;
        $rules = [];

        foreach (self::RULES as $name => [$pattern, $weight]) {
            if (preg_match($pattern, $normalized) === 1) {
                $score += $weight;
                $rules[] = $name;
            }
        }

        $level = match (true) {
            $score >= $this->attackScore => InjectionVerdict::ATTACK,
            $score >= $this->suspiciousScore => InjectionVerdict::SUSPICIOUS,
            default => InjectionVerdict::NONE,
        };

        return new InjectionVerdict($score, $level, $rules);
    }

    public static function normalize(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_KC) ?: $text;
        }

        // Zero-width characters, soft hyphen, BOM, bidi controls.
        $text = (string) preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]/u', '', $text);

        return trim((string) preg_replace('/[ \t]+/u', ' ', mb_strtolower($text)));
    }
}
