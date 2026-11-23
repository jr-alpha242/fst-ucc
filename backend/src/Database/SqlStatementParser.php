<?php

namespace FstUcc\Backend\Database;

class SqlStatementParser
{
    /**
     * Sépare un fichier SQL en instructions individuelles.
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $buffer = '';

        $length = strlen($sql);
        $quote = null;
        $lineComment = false;
        $blockComment = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            // Gestion des commentaires sur une ligne.
            if ($lineComment) {
                if ($char === "\n") {
                    $lineComment = false;
                    $buffer .= "\n";
                }

                continue;
            }

            // Gestion des commentaires multilignes.
            if ($blockComment) {
                if ($char === '*' && $next === '/') {
                    $blockComment = false;
                    $buffer .= ' ';
                    $i++;
                }

                continue;
            }

            // Gestion des chaînes entre guillemets.
            if ($quote !== null) {
                $buffer .= $char;

                if ($char === '\\' && $next !== '') {
                    $buffer .= $next;
                    $i++;
                    continue;
                }

                if ($char === $quote) {
                    if ($next === $quote) {
                        $buffer .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                }

                continue;
            }

            // Détection des chaînes de caractères.
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $buffer .= $char;
                continue;
            }

            // Commentaire SQL avec #.
            if ($char === '#') {
                $lineComment = true;
                continue;
            }

            // Commentaire SQL avec -- suivi d'un espace.
            if (
                $char === '-' &&
                $next === '-' &&
                ($i + 2 >= $length || ctype_space($sql[$i + 2]))
            ) {
                $lineComment = true;
                $i++;
                continue;
            }

            // Commentaire SQL multilignes.
            if ($char === '/' && $next === '*') {
                $blockComment = true;
                $i++;
                continue;
            }

            // Fin d'une instruction SQL.
            if ($char === ';') {
                $statement = trim($buffer);

                if ($statement !== '') {
                    $statements[] = $statement;
                }

                $buffer = '';
                continue;
            }

            $buffer .= $char;
        }

        // Récupération de la dernière instruction.
        $statement = trim($buffer);

        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }
}