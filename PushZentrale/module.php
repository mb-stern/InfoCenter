<?php

class PushZentrale extends IPSModuleStrict
{
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString('Targets', '[]');
        $this->RegisterPropertyString('Rules', '[]');
        $this->RegisterAttributeString('History', '{}');
        $this->RegisterAttributeString('Ignored', '{}');
        $this->RegisterTimer('Check', 0, 'PZST_Tick($_IPS["TARGET"]);');
    }


    private function ruleDefaults(): array
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        return array_column($form['elements'][2]['columns'], 'add', 'name');
    }

    private function classify(array $v, array $obj, array $profile): ?array
    {
        $p = ($v['VariableCustomPresentation'] ?? []) ?: ($v['VariablePresentation'] ?? []);
        $name = $obj['ObjectName'];
        $ident = $obj['ObjectIdent'] ?? '';
        if (!empty($obj['ParentID']) && preg_match('/^(status|state|zustand|level|ladung|füllstand|wert|charge|spannung|kontakt|schaltzustand)$/iu', $name)) {
            $ident .= ' ' . IPS_GetName($obj['ParentID']);
        }
        $type = $v['VariableType'];
        $options = $p['OPTIONS'] ?? ($profile['Associations'] ?? []);
        if (is_string($options)) {
            $options = json_decode($options, true) ?? [];
        }
        $icons = implode(' ', [$obj['ObjectIcon'] ?? '', $p['ICON'] ?? '', $p['ICON_TRUE'] ?? '',
            $p['ICON_FALSE'] ?? '', $profile['Icon'] ?? '']);
        $meta = $name . ' ' . $ident . ' ' . $icons . ' ' . ($p['PROFILE'] ?? '') . ' ' .
            ($profile['ProfileName'] ?? '') . ' ' . json_encode($options, JSON_UNESCAPED_UNICODE);
        $battery = preg_match('/batter|akku|low[_ -]?bat|bat(t)?[_ -]?(level|low|state|volt|charge|pct)|(^|[^a-z])batt?([^a-z]|$)/iu', $meta);
        $action = ($v['VariableCustomAction'] ?? 0) ?: ($v['VariableAction'] ?? 0);
        $switchUI = strtoupper($p['PRESENTATION'] ?? '') === '{60AE6B26-B3E2-BDB1-A3A1-BE232940664B}';
        $named = preg_match('/schalter|switch|relais|relay|steckdose|onoff|taster|fensterkontakt|türkontakt|doorcontact|windowcontact|schaltzustand/iu', $meta);
        $on = $low = null;
        $off = false;
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['Value'])) {
                continue;
            }
            $caption = trim($option['Caption'] ?? $option['Name'] ?? '');
            if (preg_match('/^(an|ein|on|aktiv|eingeschaltet)$/iu', $caption)) {
                $on = $option['Value'];
            }
            if (preg_match('/^(aus|off|inaktiv|ausgeschaltet)$/iu', $caption)) {
                $off = true;
            }
            if (preg_match('/schwach|leer|niedrig|kritisch|wechseln|\blow\b|empty/iu', $caption)) {
                $low = $option['Value'];
            }
        }
        if (!$battery && !$switchUI && !$named && !($type === 0 && $action > 1) && !($off && $on !== null)) {
            return null;
        }
        $op = $type === 0 ? 'Ein' : '=';
        $limit = $type === 3 || $type === 0 ? '' : '1';
        $hint = 'Wert und Richtung prüfen';
        $mapped = $battery ? $low : $on;
        if ($mapped !== null) {
            if ($type === 0) {
                $op = (bool) $mapped ? 'Ein' : 'Aus';
            } else {
                $limit = (string) $mapped;
            }
            $hint = 'Zustandsbezeichnung';
        } elseif ($battery && $type === 0 && preg_match('/low[_ -]?bat|bat(t|tery)?[_ -]?low|~Battery\b|schwach/i', $meta)) {
            $hint = 'Batteriewarnung';
        } elseif ($battery && in_array($type, [1, 2], true) &&
            (str_contains($p['SUFFIX'] ?? $profile['Suffix'] ?? '', '%') || str_contains($name, '%')
             || (!empty($p['PERCENTAGE']) && ($p['MAX'] ?? null) == 100 && ($p['MIN'] ?? null) == 0))) {
            $op = '<';
            $limit = '20';
            $hint = 'Prozentwert';
        } elseif ($battery || $type !== 0) {
            $limit = '';
        } elseif ($switchUI) {
            $hint = 'Schalterdarstellung';
        } elseif ($action > 1) {
            $hint = 'Schaltbare Ja/Nein-Variable';
        }
        $kind = $battery ? 'Batterie' : 'Schalter';
        $rule = ['Source' => $v['VariableID'], 'Enabled' => false, 'Op' => $op, 'Limit' => $limit,
            'Priority' => $battery ? 'Warnung' : 'Info', 'Title' => $kind,
            'Body' => $battery ? 'Batterie prüfen – {name} ({wert})' : '{name} meldet {wert}'];
        $condition = ($type !== 0 && $limit === '') ? 'Wert festlegen' : trim($op . ' ' . $limit);
        return [$rule, ['ID' => $v['VariableID'], 'Kind' => $kind, 'Hint' => $hint, 'Condition' => $condition]];
    }

    // 0 scans, a positive ID imports one draft, a negative ID hides it, -1 resets the filter.
    public function Suggest(string $Rows, int $Selection): void
    {
        $rules = json_decode($Rows, true, 512, JSON_THROW_ON_ERROR);
        $hidden = json_decode($this->ReadAttributeString('Ignored'), true) ?: [];
        if ($Selection < 0) {
            if ($Selection === -1) {
                $hidden = [];
            } else {
                $hidden[-$Selection] = true;
            }
            $this->WriteAttributeString('Ignored', json_encode($hidden));
        }
        $skip = $hidden + array_fill_keys(array_column($rules, 'Source'), true);
        $profiles = $items = [];
        $added = false;
        foreach (IPS_GetVariableList() as $id) {
            if (isset($skip[$id]) || !IPS_VariableExists($id)) {
                continue;
            }
            try {
                $v = IPS_GetVariable($id);
                $v['VariableID'] = $id;
                $p = ($v['VariableCustomPresentation'] ?? []) ?: ($v['VariablePresentation'] ?? []);
                $legacy = ($v['VariableCustomProfile'] ?? '') ?: ($v['VariableProfile'] ?? '');
                $key = $p['PROFILE'] ?? ($p ? '' : $legacy);
                if (!isset($profiles[$key])) {
                    $profiles[$key] = $key !== '' && IPS_VariableProfileExists($key) ? IPS_GetVariableProfile($key) : [];
                    $profiles[$key]['ProfileName'] = $key;
                }
                $match = $this->classify($v, IPS_GetObject($id), $profiles[$key]);
                if (!$match) {
                    continue;
                }
                [$rule, $item] = $match;
                if ($Selection === $id) {
                    $rules[] = $rule + $this->ruleDefaults();
                    $added = true;
                } else {
                    $items[] = $item + ['Path' => IPS_GetLocation($id)];
                }
            } catch (Throwable $e) {
                $this->SendDebug('Analyse', 'Variable ' . $id . ' – ' . $e->getMessage(), 0);
            }
        }
        usort($items, static fn($a, $b) => [$a['Kind'], $a['Path']] <=> [$b['Kind'], $b['Path']]);
        if ($added) {
            $this->UpdateFormField('Rules', 'values', json_encode($rules, JSON_THROW_ON_ERROR));
        }
        $this->UpdateFormField('Suggestions', 'values', json_encode($items, JSON_THROW_ON_ERROR));
    }

    private function rules(): Generator
    {
        $defaults = $this->ruleDefaults();
        $targets = [];
        foreach (json_decode($this->ReadPropertyString('Targets'), true) ?? [] as $entry) {
            $targets[] = (int) ($entry['VisuID'] ?? 0);
        }
        $targets = array_unique($targets ?: [0]);
        foreach (json_decode($this->ReadPropertyString('Rules'), true) ?? [] as $i => $row) {
            $row += $defaults;
            if ($row['Enabled']) {
                // Only the global list controls delivery, including for legacy rules.
                foreach ($targets as $id) {
                    $row['Target'] = $id;
                    yield $i => $row;
                }
            }
        }
    }

    private function channel(int $id): string
    {
        if (!$id || !IPS_InstanceExists($id)) {
            return '';
        }
        $module = IPS_GetInstance($id)['ModuleInfo']['ModuleID'];
        return IPS_GetModule($module)['Prefix'];
    }

    private function errorFor(array $r): string
    {
        if (!IPS_VariableExists((int) $r['Source'])) {
            return 'Variable fehlt';
        }
        if (!in_array($this->channel($r['Target']), ['VISU', 'WFC'], true)) {
            return 'Globale Ziel-Visu auswählen (Kachel oder WebFront)';
        }
        if (!trim($r['Body'])) {
            return 'Nachricht fehlt';
        }
        if ($r['Presence'] && (!IPS_VariableExists((int) $r['Presence']) ||
            IPS_GetVariable((int) $r['Presence'])['VariableType'] !== 0)) {
            return 'Anwesenheit muss eine Ja/Nein-Variable sein';
        }
        foreach (['From', 'Until'] as $key) {
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $r[$key])) {
                return 'Zeit im Format HH:MM eingeben';
            }
        }
        $type = IPS_GetVariable((int) $r['Source'])['VariableType'];
        if (in_array($r['Op'], ['Ein', 'Aus'], true)) {
            return $type === 0 ? '' : 'Ein/Aus benötigt eine Ja/Nein-Variable';
        }
        if ($type === 3) {
            return in_array($r['Op'], ['=', '!='], true) ? '' : 'Text nur mit = oder != vergleichen';
        }
        return is_numeric(str_replace(',', '.', $r['Limit'])) ? '' : 'Zahl als Vergleichswert eingeben';
    }

    public function CheckRules(): string
    {
        $errors = [];
        $rows = [];
        foreach ($this->rules() as $i => $r) {
            $rows[$i] = true;
            if ($error = $this->errorFor($r)) {
                $errors[] = 'Zeile ' . ($i + 1) . ' / Visu ' . $r['Target'] . ' – ' . $error;
            }
        }
        return $errors ? implode(PHP_EOL, $errors) : count($rows) . ' aktive Regeln geprüft. Keine Fehler.';
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        foreach ($this->GetMessageList() as $id => $messages) {
            $this->UnregisterMessage($id, VM_UPDATE);
        }
        foreach ($this->GetReferenceList() as $id) {
            $this->UnregisterReference($id);
        }
        $watch = $refs = [];
        $valid = true;
        $history = json_decode($this->ReadAttributeString('History'), true);
        $keep = [];
        foreach ($this->rules() as $r) {
            if ($this->errorFor($r)) {
                $valid = false;
                continue;
            }
            $key = $this->keyFor($r);
            $keep[$key] = $history[$key] ?? [];
            $refs[$r['Target']] = true;
            $watch[$r['Source']] = true;
            if ($r['Presence']) {
                $watch[$r['Presence']] = true;
            }
        }
        foreach ($watch + $refs as $id => $_) {
            $this->RegisterReference((int) $id);
            if (isset($watch[$id])) {
                $this->RegisterMessage((int) $id, VM_UPDATE);
            }
        }
        $this->WriteAttributeString('History', json_encode($keep));
        $this->SetTimerInterval('Check', $watch ? 15000 : 0);
        $this->SetStatus($valid ? 102 : 201);
    }

    private function keyFor(array $r): string
    {
        ksort($r);
        return hash('sha256', json_encode($r));
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === VM_UPDATE && ($Data[1] ?? true)) {
            $this->evaluate($SenderID, $Data[0]);
        }
    }

    public function Tick(): void
    {
        $this->evaluate(0, null);
    }

    private function evaluate(int $sender, mixed $value): void
    {
        $lock = 'PushZentrale.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            return;
        }
        try {
            $old = $this->ReadAttributeString('History');
            $history = json_decode($old, true);
            foreach ($this->rules() as $i => $r) {
                $id = (int) $r['Source'];
                if ($sender && $sender !== $id && $sender !== (int) $r['Presence']) {
                    continue;
                }
                $key = $this->keyFor($r);
                if (!isset($history[$key]) || $this->errorFor($r)) {
                    continue;
                }
                try {
                    $current = $sender === $id ? $value : GetValue($id);
                    $this->step($r, $history[$key], $current, time());
                } catch (Throwable $e) {
                    $history[$key]['retry'] = time() + 300;
                    $this->LogMessage('Zeile ' . ($i + 1) . ' / Visu ' . $r['Target'] . ' – ' . $e->getMessage(), KL_ERROR);
                }
            }
            $new = json_encode($history);
            if ($old !== $new) {
                $this->WriteAttributeString('History', $new);
            }
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function matches(array $r, mixed $v): bool
    {
        $limit = is_string($v) ? $r['Limit'] : (float) str_replace(',', '.', $r['Limit']);
        $equal = is_string($v) ? $v === $limit : (float) $v === $limit;
        return match ($r['Op']) {
            'Ein' => $v === true, 'Aus' => $v === false,
            '=' => $equal, '!=' => !$equal,
            '>' => $v > $limit, '<' => $v < $limit,
            '>=' => $v >= $limit, '<=' => $v <= $limit,
            default => false
        };
    }

    private function step(array $r, array &$s, mixed $value, int $now): void
    {
        $t = date('H:i', $now);
        $a = $r['From'];
        $b = $r['Until'];
        $allowed = $a < $b ? ($a <= $t && $t < $b) : ($t >= $a || $t < $b);
        if ($r['Presence']) {
            $allowed = $allowed && (bool) GetValue((int) $r['Presence']) !== (bool) $r['Away'];
        }
        if (!$this->matches($r, $value)) {
            unset($s['since']);
            if (!empty($s['sent']) && $allowed && trim($r['Clear'])) {
                if ($now < ($s['retry'] ?? 0)) {
                    return;
                }
                $this->notify($r, $r['Clear'], $value, true);
            }
            unset($s['sent'], $s['retry']);
            return;
        }
        $s['since'] ??= $now;
        $elapsed = $now - ($s['last'] ?? 0);
        if (!$allowed || $now < ($s['retry'] ?? 0) || $now - $s['since'] < 60 * $r['Delay']
            || $elapsed < 60 * $r['Cooldown']
            || (!empty($s['sent']) && (!$r['Repeat'] || $elapsed < 60 * $r['Repeat']))) {
            return;
        }
        $this->notify($r, $r['Body'], $value, false);
        $s['last'] = $now;
        $s['sent'] = true;
        unset($s['retry']);
    }

    private function notify(array $r, string $body, mixed $value, bool $clear): void
    {
        $id = (int) $r['Source'];
        $vars = ['{name}' => IPS_GetName($id), '{wert}' => is_bool($value) ? ($value ? 'Ein' : 'Aus') : (string) $value,
                 '{zeit}' => date('H:i')];
        $prefix = $clear ? 'Entwarnung – ' : $r['Priority'] . ' – ';
        $title = $this->shorten($prefix . strtr($r['Title'], $vars), 32);
        $text = $this->shorten(strtr($body, $vars), 256);
        $target = $r['Target'];
        $ok = match ($this->channel($target)) {
            'VISU' => VISU_PostNotificationEx($target, $title, $text, '', $r['Sound'], 0),
            'WFC' => WFC_PushNotification($target, $title, $text, $r['Sound'], 0),
            default => false
        };
        if ($ok === false || $ok === 0) {
            throw new RuntimeException('Versand fehlgeschlagen. Neuer Versuch in fünf Minuten.');
        }
    }

    private function shorten(string $text, int $limit): string
    {
        preg_match('/^.{0,' . $limit . '}/us', $text, $match);
        return $match[0] ?? '';
    }
}
