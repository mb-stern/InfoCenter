<?php

class InfoCenter extends IPSModuleStrict
{
    // Total nominal voltage, then low and empty in volts.
    private const ALKALINE = ['V1p5'=>1,'Alk2'=>2,'Alk3'=>3,'Alk4'=>4,'Alk5'=>5,'Series6'=>6,'Alk7'=>7,'Series8'=>8];
    private const OLD_PACKS = ['V3'=>'Alk2','V4p5'=>'Alk3','V6'=>'Alk4'];
    private const VOLTS = [
        'Lithium' => [2.58, 2.3], // 3 V CR
        'V1p5' => [1.15, 1.05], // 1,5 V Alkali
        'V1p55' => [1.4, 1.3], // 1,55 V
        'V3' => [2.58, 2.3], // 3 V
        'V4p5' => [3.9, 3.525], // 4,5 V
        'V6' => [5.16, 4.6], // 6 V
        'V9' => [7.335, 6.3], // 9 V
        'V12' => [9.833, 8.75], // 12 V
    ];

    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyBoolean('ExtendedSearch', false);
        $this->RegisterPropertyBoolean('UseMelderOrder', false);
        foreach (self::SEARCH_NAMES as $key => $_) {
            $this->RegisterPropertyString($key, '');
        }
        foreach (self::VOLTS as $cell => $limits) {
            foreach (['Low', 'Empty'] as $index => $field) {
                $this->RegisterPropertyFloat('Volt' . $cell . $field, $limits[$index]);
            }
        }
        $this->RegisterPropertyInteger('LowPercent', 20);
        $this->RegisterPropertyInteger('EmptyPercent', 5);
        $this->RegisterPropertyString('LaMetricURL', '');
        $this->RegisterPropertyString('LaMetricKey', '');
        $this->RegisterPropertyString('VoiceURL', 'https://api-v3.voicemonkey.io/announce');
        $this->RegisterPropertyString('VoiceToken', '');
        $this->RegisterPropertyString('PushoverToken', '');
        $this->RegisterPropertyString('PushoverUser', '');
        $this->RegisterPropertyString('PushoverAccounts', '');
        $this->RegisterPropertyString('VoiceDevice', '');
        $this->RegisterPropertyString('VoiceSpeakers', '[]');
        $this->RegisterPropertyString('Targets', '[]');
        $this->RegisterPropertyString('MailTargets', '[]');
        $this->RegisterPropertyInteger('SMSInstance', 0); // Legacy single gateway
        $this->RegisterPropertyString('SMSTargets', '[]');
        $this->RegisterPropertyString('SMSRecipients', '[]');
        $this->RegisterPropertyString('Rules', '[]');
        $this->RegisterAttributeString('SourceNames', '{}');
        $this->RegisterAttributeString('History', '{}');
        $this->RegisterAttributeString('Ignored', '{}');
        $this->RegisterAttributeString('Outbox', '[]');
        $this->RegisterAttributeString('PushoverQuota', '{}');
        $this->RegisterAttributeString('VoiceQuota', '{}');
        $this->RegisterTimer('Delivery', 0, 'PZST_DeliverNext($_IPS["TARGET"]);');
        $this->RegisterTimer('Check', 0, 'PZST_Tick($_IPS["TARGET"]);');
    }

    private function reachabilityMap(array $ids): array
    {
        $hm = '{EE4A81C6-5C90-4DB7-AD2F-F6BBD521412E}';
        $map = $devices = $channels = [];
        foreach ($ids as $id) {
            if (!IPS_VariableExists($id)) {
                continue;
            }
            $parent = IPS_GetObject($id)['ParentID'] ?? 0;
            if (!$parent || !IPS_InstanceExists($parent)) {
                continue;
            }
            $instance = IPS_GetInstance($parent);
            $map[$id] = ['parent'=>$parent];
            $direct = @IPS_GetObjectIDByIdent('UNREACH', $parent);
            if ($direct && $direct !== $id && IPS_VariableExists($direct)) {
                $map[$id]['flag'] = $direct;
            } elseif ($instance['ModuleInfo']['ModuleID'] === $hm) {
                $address = (string) IPS_GetProperty($parent, 'Address');
                $devices[$id] = $instance['ConnectionID'] . '/' . preg_replace('/:\d+$/', '', $address);
            }
        }
        if ($devices) {
            foreach (IPS_GetInstanceListByModuleID($hm) as $parent) {
                $address = (string) IPS_GetProperty($parent, 'Address');
                if (!str_ends_with($address, ':0')) {
                    continue;
                }
                $flag = @IPS_GetObjectIDByIdent('UNREACH', $parent);
                if ($flag && IPS_VariableExists($flag)) {
                    $channels[IPS_GetInstance($parent)['ConnectionID'] . '/' . substr($address, 0, -2)] = $flag;
                }
            }
            foreach ($devices as $id => $key) {
                if (isset($channels[$key]) && $channels[$key] !== $id) {
                    $map[$id]['flag'] = $channels[$key];
                }
            }
        }
        return $map;
    }

    private function communicationError(int $id, array $map): string
    {
        if (!$id || !IPS_VariableExists($id)) {
            return $id ? 'Variable gelöscht oder nicht vorhanden' : 'Variable fehlt';
        }
        $parent = $map[$id]['parent'] ?? 0;
        if ($parent && (!IPS_InstanceExists($parent) || (IPS_GetInstance($parent)['InstanceStatus'] ?? 102) >= 200)) {
            return 'Geräteinstanz meldet Fehler';
        }
        $flag = $map[$id]['flag'] ?? 0;
        if ($flag) {
            if (!IPS_VariableExists($flag)) {
                return 'Erreichbarkeitsvariable fehlt';
            }
            if (GetValue($flag)) {
                return 'Gerät nicht erreichbar';
            }
        }
        return (IPS_GetVariable($id)['VariableUpdated'] ?? 1) === 0 ? 'Noch kein Messwert' : '';
    }

    private const CHECK_SECONDS = 15;

    private function liveGroups(): array
    {
        $groups = [];
        $seen = $states = $groupOrder = $details = [];
        $history = json_decode($this->ReadAttributeString('History'), true) ?: [];
        $names = json_decode($this->ReadAttributeString('SourceNames'), true) ?: [];
        $map = json_decode($this->GetBuffer('Reachability'), true) ?: [];
        foreach ($this->rules() as $index => $rule) {
            $name = in_array($rule['GroupName'], self::CONTACT_GROUPS, true) ? 'Tür-/Fensterkontakte' : $rule['GroupName'];
            if (isset($seen[$index])) {
                continue;
            }
            $seen[$index] = true;
            // Keep group positions stable even when a condition hides the first detector.
            $groupOrder[$name ?: 'Meldungen'] ??= $index;
            $gateOpen = $this->gateOpen($rule);
            $id = (int) $rule['Source'];
            try {
                $problem = $this->communicationError($id, $map);
            } catch (Throwable $e) {
                $problem = 'Status nicht lesbar';
            }
            $interval = $rule['Op'] === 'Intervall';
            $name = $name ?: ($problem === '' ? 'Meldungen' : 'Kommunikation');
            $hasDetails = $name !== 'Intervallmeldungen';
            if ($hasDetails) {
                // Keep separate detectors even when they share a variable or have several destinations.
                $details[$name][$index] = [
                    'device'=>trim($rule['DeviceLabel'] ?? '') ?: ($names[$id] ?? 'Melder'),
                    'source'=>'#' . $id, 'value'=>$problem ?: 'Nicht verfügbar', 'issue'=>true, 'blocked'=>!$gateOpen
                ];
            }
            if (!$gateOpen && !$hasDetails) {
                continue;
            }
            if ($interval && $problem === '') {
                $snapshot = $history[$this->keyFor($rule)]['tile'] ?? null;
                if (!$snapshot || $snapshot['until'] <= microtime(true)) {
                    continue;
                }
            }
            // Additional conditions gate alerts, not membership in a monitored group.
            $groups[$name] ??= ['name'=>$name, 'items'=>[], 'invalid'=>0, 'issues'=>[]];
            $states[$name][$id] ??= 'unknown';
            if ($problem !== '') {
                $groups[$name]['issues'][$id] = (IPS_VariableExists($id) ? $this->deviceLabel($id) : ($names[$id] ?? $rule['Title'])) . ' (#' . $id . ') – ' . $problem;
                continue;
            }
            // Show live conditions independently of notification delivery.
            $rule['AutoPush'] = false;
            $rule['GroupName'] = $name;
            try {
                $value = $interval ? $snapshot['value'] : GetValue($id);
                $variable = IPS_GetVariable($id);
                if (($variable['VariableUpdated'] ?? 1) === 0 || $value === null) {
                    $groups[$name]['invalid']++;
                    continue;
                }
                $labels = $this->labelsFor($variable, $value);
                $key = is_bool($value) ? (string) (int) $value : (string) $value;
                $display = $labels[$key] ?? (is_bool($value) ? ($value ? 'Ein' : 'Aus') : (string) $value);
                if (str_starts_with($rule['BatteryMode'], 'Matter')) {
                    $display = ($value / 2) . ' %';
                }
                if ($name === 'Tür-/Fensterkontakte' && !$labels && is_bool($value)) {
                    $display = $value ? 'Offen' : 'Geschlossen';
                }
                if ($hasDetails) {
                    $details[$name][$index]['device'] = trim($rule['DeviceLabel'] ?? '') ?: $this->deviceLabel($id);
                    $details[$name][$index]['source'] = IPS_GetLocation($id);
                    $details[$name][$index]['value'] = $name === 'Tür-/Fensterkontakte' && is_bool($value)
                        ? $display : $this->reading($rule, $value, $labels);
                    if ($name === 'Fertigmelder' && $rule['Op'] === '100 %' && $this->validProgress($value)) {
                        $details[$name][$index]['value'] = str_replace('.', ',', (string) $value) . ' %';
                    }
                    $details[$name][$index]['issue'] = false;
                }
                if (!$gateOpen) {
                    continue;
                }
                $condition = $this->errorFor($rule) === '' ? $this->condition($rule, $value) : null;
                if ($condition === null) {
                    $groups[$name]['invalid']++;
                    if ($hasDetails) {
                        $details[$name][$index]['issue'] = true;
                    }
                    continue;
                }
                $states[$name][$id] = match (true) {
                    preg_match('/^(geschlossen|zu|closed|shut)$/iu', trim($display)) === 1 => 'closed',
                    preg_match('/^(geöffnet|offen|open|opened)$/iu', trim($display)) === 1 => 'open',
                    preg_match('/^(ok|i\.?\s*o\.?|trocken|dry|kein wasser|kein alarm|normal)$/iu', trim($display)) === 1 => 'ok',
                    !$labels && is_bool($value) && $rule['Op'] === 'Ein' && !$value => 'inactive',
                    default => 'unknown'
                };
                $cycle = [];
                if ($rule['Finish']) {
                    $rule['Timing'] = $history[$this->keyFor($rule)] ?? [];
                    if ($name === 'Fertigmelder') {
                        $cycle = $this->cycleStatus($rule, $value);
                        $details[$name][$index]['device'] = $cycle['device'];
                        $details[$name][$index]['value'] = preg_replace('/^·\s*/u', '', $cycle['status']) . ' · ' . $details[$name][$index]['value'];
                        $cycle['order'] = $index;
                        $cycle['sourceID'] = $id;
                        if ($cycle['phase'] !== 'finished') {
                            $groups[$name]['machines'][$id] = $cycle;
                            continue;
                        }
                        // A confirmed completion can outlive the live percentage reading.
                        $condition[0] = true;
                    } elseif (empty($rule['Timing']['ready'])) {
                        continue;
                    }
                }
                if ($hasDetails && $name !== 'Fertigmelder' && $condition[0]) {
                    $details[$name][$index]['priority'] = $condition[1] ? 'Alarm' : $rule['Priority'];
                }
                if (!$condition[0] || isset($groups[$name]['items'][$id])) {
                    continue;
                }
                [$title, $text, $device, $reading] = $this->message($rule, $value, $rule['Body'], false, $tokens);
                if ($name === 'Meldungen') {
                    $device = $title;
                    $reading = $text;
                }
                if ($name === 'Intervallmeldungen') {
                    $device = $tokens['{gerät}'];
                    $reading = $tokens['{messwert}'];
                    $cycle['sourceID'] = $id;
                }
                if ($name === 'Tür-/Fensterkontakte') {
                    $reading = $display;
                }
                if ($name === 'Batterien') {
                    $status = $tokens['{zustand}'];
                    $mode = $rule['BatteryMode'];
                    if (str_starts_with($mode, 'Volt')) {
                        $reading = number_format($value, round($value, 2) == $value ? 2 : 3, ',', '') . ' V';
                    } elseif (str_starts_with($mode, 'Prozent') || str_starts_with($mode, 'Matter')) {
                        $percent = str_starts_with($mode, 'Matter') ? $value / 2 : $value;
                        $reading = str_replace('.', ',', (string) $percent) . ' %';
                    }
                    $reading = is_bool($value) || $reading === '' || $reading === $status
                        ? $status : $status . ' · ' . $reading;
                }
                if ($rule['Finish']) {
                    [$times] = $this->finishTimes($rule);
                    $reading = 'Fertig' . ($times['{endzeit}'] === '–' ? '' : ' um ' . $times['{endzeit}'] . ' Uhr')
                        . ($times['{laufzeit}'] === '–' ? '' : ' · Laufzeit ' . $times['{laufzeit}']);
                }
                if ($hasDetails && $name === 'Batterien') {
                    $details[$name][$index]['value'] = $reading;
                }
                $groups[$name]['items'][$id] = $cycle + [
                    'source'=>IPS_GetLocation($id), 'device'=>$device, 'value'=>$reading,
                    'priority'=>$condition[1] ? 'Alarm' : $rule['Priority']
                ];
            } catch (Throwable $e) {
                if ($hasDetails) {
                    $details[$name][$index]['issue'] = true;
                }
                $groups[$name]['invalid']++;
            }
        }
        foreach ($groups as &$group) {
            $group['issues'] = array_values($group['issues']);
            $group['invalid'] += count($group['issues']);
            if ($group['name'] === 'Fertigmelder') {
                $group['machines'] = array_values(array_diff_key($group['machines'] ?? [], $group['items']));
            }
            $group['items'] = array_values($group['items']);
            $readings = $states[$group['name']];
            $group['total'] = count($readings);
            if (isset($details[$group['name']])) {
                $group['details'] = array_values($details[$group['name']]);
                $group['total'] = count($group['details']);
            }
            $group['summary'] = $this->groupSummary($group, $readings, $ok);
            $group['ok'] = $ok;
        }
        unset($group);
        if (isset($groups['Meldungen']) && !$groups['Meldungen']['items'] && !$groups['Meldungen']['invalid']) {
            unset($groups['Meldungen']);
        }
        if ($this->ReadPropertyBoolean('UseMelderOrder')) {
            uksort($groups, static fn($a, $b) => ($groupOrder[$a] ?? PHP_INT_MAX) <=> ($groupOrder[$b] ?? PHP_INT_MAX));
        } else {
            // Preserve the previous layout until the first saved drag-and-drop.
            foreach (['Fertigmelder', 'Intervallmeldungen'] as $name) {
                if (isset($groups[$name])) {
                    $last = $groups[$name];
                    unset($groups[$name]);
                    $groups[$name] = $last;
                }
            }
        }
        return array_values($groups);
    }

    private function groupSummary(array $group, array $states, ?bool &$ok): string
    {
        $ok = false;
        $name = $group['name'];
        $count = count($group['items']);
        $total = $group['total'];
        if ($name === 'Intervallmeldungen' && $count) {
            $items = array_map(static fn($item) => $item['device'] . ' · ' . $item['value'], $group['items']);
            if ($group['invalid']) {
                $items[] = $group['invalid'] . ' nicht verfügbar';
            }
            return implode("\n", $items);
        }
        if ($name === 'Tür-/Fensterkontakte' && $count) {
            $labels = [];
            foreach ($group['items'] as $item) {
                $state = preg_match('/^(offen|geöffnet|open|opened)$/iu', trim($item['value'])) ? 'offen' : $item['value'];
                $labels[] = $item['device'] . ' · ' . $state;
            }
            return implode("\n", $labels)
                . ($group['invalid'] ? "\n" . $group['invalid'] . ' nicht verfügbar' : '');
        }
        if ($name === 'Fertigmelder') {
            $lines = [];
            foreach (array_merge($group['items'], $group['machines']) as $machine) {
                if ($machine['phase'] !== 'idle') {
                    $lines[] = $machine['device'] . ' ' . $machine['status'];
                }
            }
            if ($group['invalid']) {
                $lines[] = 'Fertigmelder · ' . $group['invalid'] . ' nicht verfügbar';
            }
            $ok = !$group['invalid'] && !array_filter($group['machines'], static fn($m) => $m['phase'] !== 'idle');
            return $lines ? implode("\n", $lines) : 'Keine Geräte in Betrieb';
        }
        if ($group['invalid']) {
            return $name . ' · ' . $count . ' aktiv · ' . $group['invalid'] . ' nicht verfügbar';
        }
        if (!$count && $total > 0 && $name === 'Batterien') {
            $ok = true;
            return in_array(true, array_column($group['details'], 'blocked'), true)
                ? 'Keine aktiven Batteriemeldungen' : 'Alle Batterien in Ordnung';
        }
        if (!$count && $total > 0 && $name === 'Warnmeldungen') {
            $ok = true;
            return 'Keine aktiven Warnmeldungen';
        }
        if ($name === 'Tür-/Fensterkontakte' && !$count && !array_diff($states, ['closed'])) {
            $ok = true;
            return 'Alle Tür-/Fensterkontakte geschlossen';
        }
        if (!$count && $total > 0 && !in_array($name, ['Tür-/Fensterkontakte','Intervallmeldungen','Meldungen','Kommunikation'], true)) {
            $ok = true;
            return 'Keine aktiven ' . $name;
        }
        return $name . ' · ' . ($count ? $count . ' von ' . $total . ' aktiv' : 'Keine aktiven Meldungen');
    }

    private function refreshTile(bool $force = false): void
    {
        $groups = $this->liveGroups();
        $data = $groups ? ['groups'=>$groups] : [];
        $signature = hash('sha256', json_encode($data));
        if (!$force && $signature === $this->GetBuffer('GroupState')) {
            return;
        }
        $this->SetBuffer('GroupState', $signature);
        $this->UpdateVisualizationValue(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function GetVisualizationTile(): string
    {
        $json = json_encode(['groups'=>$this->liveGroups()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
        return str_replace('/*INITIAL*/[]', $json, file_get_contents(__DIR__ . '/module.html'));
    }

    private const OLD_BATTERY_TEXTS = [
        'Batterie prüfen – {name} ({wert})',
        'Batterie wechseln – {name} ({wert} V)'
    ];

    public function MelderMoved(): void
    {
        // Keep this in the form draft so cancelling also discards the layout change.
        $this->UpdateFormField('UseMelderOrder', 'value', true);
    }

    public function GetConfigurationForm(): string
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        $this->addCustomPacks($form['elements'][0]['form']);
        $this->addCustomPacks($form['elements'][0]['columns'], true);
        $rows = json_decode($this->ReadPropertyString('Rules'), true) ?: [];
        $defaults = $this->ruleDefaults();
        // Keep the editor selection and the custom name separate from the displayed group.
        $columns = &$form['elements'][0]['columns'];
        $groupIndex = array_search('GroupName', array_column($columns, 'name'), true);
        $columns[$groupIndex]['visible'] = false;
        array_splice($columns, $groupIndex, 0, [[
            'name'=>'GroupPreview', 'caption'=>'Gruppe', 'width'=>$columns[$groupIndex]['width'],
            'add'=>'', 'visible'=>true, 'save'=>false
        ]]);
        unset($columns);
        $position = array_search('AutoPush', array_column($form['elements'][0]['columns'], 'name'), true);
        array_splice($form['elements'][0]['columns'], $position, 0, [[
            'name'=>'ChannelPreview', 'caption'=>'Nachrichtenkanäle', 'width'=>'240px',
            'add'=>'', 'visible'=>true, 'save'=>false
        ]]);
        $form['elements'][0]['columns'][$position + 1]['add'] = $this->hasPushTarget();
        // Keep the stored Limit for manual comparisons and existing history keys.
        $table = &$form['elements'][0];
        $index = array_search('Limit', array_column($table['columns'], 'name'), true);
        $table['columns'][$index]['visible'] = false;
        array_splice($table['columns'], $index, 0, [[
            'name'=>'LimitPreview', 'caption'=>'Grenzwert', 'width'=>'88px',
            'add'=>'', 'visible'=>true, 'save'=>false
        ]]);
        $inputs = ["'LowPercent' => \$LowPercent ?? null"];
        foreach ($form['elements'][2]['items'] as $item) {
            $name = $item['items'][1]['name'] ?? '';
            if (!str_starts_with($name, 'Volt')) {
                continue;
            }
            $inputs[] = "'$name' => $" . $name . ' ?? null';
        }
        $refresh = ' if (isset($Rules)) { $limits = []; foreach ($Rules as $row) { '
            . '$limits[] = [$row["BatteryMode"] ?? "Manuell", $row["CellType"] ?? "Unknown", $row["Limit"] ?? "", $row["LimitPreview"] ?? null]; } '
            . 'PZST_RefreshLimits($id, json_encode($limits), json_encode([' . implode(',', $inputs) . '])); }';
        $table['onAdd'] .= $refresh;
        $table['onEdit'] .= $refresh;
        $this->bindLimitInputs($form['elements'][2], $refresh);
        $form['elements'][0]['columns'][] = [
            'name'=>'MessagePreview', 'caption'=>'Nachricht', 'width'=>'auto',
            'add'=>'', 'visible'=>true, 'save'=>false
        ];
        $changed = false;
        foreach ($rows as &$row) {
            // The new-row default must not activate legacy entries without a saved flag.
            $row['Enabled'] ??= false;
            $changed = $this->migrateRow($row) || $changed;
            if (!empty($row['ToPushover']) && !isset($row['PushoverSelection'])) {
                $row = $this->withRecipientSelections($row);
                $changed = true;
            }
            if (!empty($row['ToSMS']) && !isset($row['SMSGateway'])) {
                $row['SMSGateway'] = $this->ReadPropertyInteger('SMSInstance');
                $changed = true;
            }
            $group = $this->groupName($row);
            if (in_array($group, ['Tür-/Fensterkontakte', 'Warnmeldungen', 'Hinweise'], true) && $row['GroupName'] !== $group) {
                $row['GroupName'] = $group;
                $row['CustomGroup'] = '';
                $changed = true;
            }
            if (in_array($row['Body'] ?? '', self::OLD_BATTERY_TEXTS, true)) {
                $row['Body'] = '{meldung}';
                $changed = true;
            }
            if (!empty($row['ToMail']) && !isset($row['MailSelection'])) {
                $row = $this->withRecipientSelections($row);
                $changed = true;
            }
            if ($this->restoreMessageTexts($row, $defaults)) {
                $changed = true;
            }
            $row['Op'] ??= 'Ein';
            $changed = $this->splitState($row) || $changed;
            $row += $defaults;
            $gates = $this->gateFormRows($row);
            if ($row['GateRows'] !== $gates || !empty($row['GateID']) || isset($row['GateList'])) {
                $row['GateRows'] = $gates;
                $row['GateID'] = 0;
                $row['GateOp'] = 'Ein';
                $row['GateValue'] = '';
                unset($row['GateList']);
                $changed = true;
            }
            $row['LimitPreview'] = $this->limitPreview($row);
            $row['GroupPreview'] = $this->groupName($row);
            $row['ChannelPreview'] = $this->channelPreview($row);
            $row['MessagePreview'] = $this->listMessage($row);
        }
        unset($row);
        // Keep enough room for the longest channel list.
        $separators = 0;
        foreach ($rows as $entry) {
            $separators = max($separators, substr_count($entry['ChannelPreview'], ' · '));
        }
        if ($separators >= 3) {
            $form['elements'][0]['columns'][$position]['width'] = [3=>'305px',4=>'350px',5=>'440px'][$separators];
        }
        $form['elements'][0]['values'] = $rows;
        foreach ([1=>'Visu', 4=>'Mail', 5=>'SMS'] as $index => $kind) {
            $form['elements'][3]['items'][$index]['items'][0]['values'] = $this->instanceRows($kind);
        }
        $errors = $this->ruleErrors();
        $form['elements'][3]['items'][3]['items'][9]['caption'] =
            $this->voiceQuotaCaption(trim($this->ReadPropertyString('VoiceURL')), trim($this->ReadPropertyString('VoiceToken')));
        $form['elements'][3]['items'][6]['items'][6]['caption'] =
            $this->quotaCaption(trim($this->ReadPropertyString('PushoverToken')));
        if ($this->ReadPropertyString('PushoverAccounts') === '') {
            $accounts = &$form['elements'][3]['items'][6]['items'][2];
            $accounts['loadValuesFromConfiguration'] = false;
            $accounts['values'] = $this->pushoverRows();
        }
        $errors = trim($errors . PHP_EOL . $this->recipientErrors());
        $form['actions'][0]['visible'] = $errors !== '';
        $form['actions'][0]['caption'] = $errors;
        if ($changed) {
            $form['elements'][0]['loadValuesFromConfiguration'] = false;
        }
        $initial = [];
        $defaults['AutoPush'] = $form['elements'][0]['columns'][$position + 1]['add'];
        foreach ($defaults as $key => $default) {
            $initial[] = var_export($key, true) . ' => $Rules["' . $key . '"] ?? ' . var_export($default, true);
        }
        $form['elements'][0]['form'] = 'return json_decode(PZST_RuleEditor($id, json_encode([' . implode(', ', $initial) . '], JSON_THROW_ON_ERROR)), true, 512, JSON_THROW_ON_ERROR);';
        return json_encode($form);
    }

    private function labelsFor(array $v, mixed $current = null, ?array &$ranges = null): array
    {
        $presentation = ($v['VariableCustomPresentation'] ?? []) ?: ($v['VariablePresentation'] ?? []);
        $profile = $presentation['PROFILE'] ?? ($presentation ? '' : (($v['VariableCustomProfile'] ?? '') ?: ($v['VariableProfile'] ?? '')));
        $ranges = [];
        $decode = static function ($entries): array {
            return is_array($entries) ? $entries : (array) json_decode((string) $entries, true);
        };
        $entries = $decode($presentation['OPTIONS'] ?? []);
        if (!$entries && !empty($presentation['INTERVALS_ACTIVE'])) {
            $entries = $decode($presentation['INTERVALS'] ?? []);
        }
        if (!$entries && $profile !== '' && IPS_VariableProfileExists($profile)) {
            $entries = IPS_GetVariableProfile($profile)['Associations'] ?? [];
        }
        $labels = [];
        foreach ($entries as $entry) {
            $value = $entry['Value'] ?? $entry['IntervalMinValue'] ?? null;
            $caption = trim((string) ($entry['Caption'] ?? $entry['Name'] ?? $entry['ConstantValue'] ?? ''));
            if ($caption !== '' && $value !== null) {
                $key = (string) (is_bool($value) ? (int) $value : $value);
                if (isset($entry['IntervalMinValue'])) {
                    $max = $entry['IntervalMaxValue'] ?? $value;
                    if (!($entry['ConstantActive'] ?? true) || !is_numeric($value) || !is_numeric($max) || $max < $value) {
                        continue;
                    }
                    $ranges[$key] = $max;
                    if (is_numeric($current) && $current >= $value && $current <= $max) {
                        $labels[(string) $current] ??= $caption;
                    }
                }
                $labels[$key] = $caption;
            }
        }
        return $labels;
    }

    // Split legacy operators for editing only. Never infer a state from a stale limit.
    private function splitState(array &$row, string $prefix = ''): bool
    {
        $op = $row[$prefix.'Op'] ?? '';
        if (!in_array($op, ['Ein','Aus'], true) && !str_starts_with($op, 'Status ')) {
            return false;
        }
        $row[$prefix.'State'] = $op;
        $row[$prefix.'Op'] = '=';
        $row[$prefix === '' ? 'Limit' : 'GateValue'] = '';
        return true;
    }

    private function stateChoices(int $id, string $selected = ''): array
    {
        $states = $id && IPS_VariableExists($id) ? $this->stateOptions(IPS_GetVariable($id)) : [];
        if ($selected !== '' && !in_array($selected, array_column($states, 'value'), true)) {
            $states[] = ['caption'=>$selected.' (bisher)', 'value'=>$selected];
        }
        $states[] = ['caption'=>'Freier Wert', 'value'=>''];
        return $states;
    }

    private function choices(int $id, bool $interval = false, bool $finish = false): array
    {
        if (!$id || !IPS_VariableExists($id)) {
            return [['caption'=>'Zuerst Variable auswählen', 'value'=>'=']];
        }
        $v = IPS_GetVariable($id);
        $options = [];
        $ops = ['='=>'Gleich', '!='=>'Ungleich'];
        if (in_array($v['VariableType'], [1,2], true)) {
            $ops += ['<'=>'Kleiner als', '<='=>'Kleiner oder gleich', '>'=>'Grösser als', '>='=>'Grösser oder gleich'];
        }
        foreach ($ops as $key => $caption) {
            $options[] = ['caption'=>$caption, 'value'=>$key];
        }
        if ($interval && in_array($v['VariableType'], [1,2], true)) {
            $options[] = $finish
                ? ['caption'=>'100 % (Fortschritt)', 'value'=>'100 %']
                : ['caption'=>'Nach Zeitintervall', 'value'=>'Intervall'];
        }
        return $options;
    }

    private function stateOptions(array $v): array
    {
        $labels = $this->labelsFor($v, null, $ranges);
        $options = [];
        if ($v['VariableType'] === 0) {
            $options = [
                ['caption'=>$labels[1] ?? 'Ein', 'value'=>'Ein'],
                ['caption'=>$labels[0] ?? 'Aus', 'value'=>'Aus']
            ];
        } else {
            foreach ($labels as $value => $caption) {
                $bounds = isset($ranges[$value]) ? $value . ' bis ' . $ranges[$value] : $value;
                $options[] = ['caption'=>$caption . ' (' . $bounds . ')', 'value'=>'Status ' . $value];
            }
        }
        return $options;
    }

    private function gateFormRows(array $draft): array
    {
        $rows = $this->conditions($draft);
        foreach ($rows as &$entry) {
            $this->splitState($entry, 'Gate');
        }
        unset($entry);
        return $rows;
    }

    private function gateList(array $draft): array
    {
        $rows = $this->gateFormRows($draft);
        // The nested list is saved by Symcon. Callbacks only update the dialog.
        $sync = '$count = 0; foreach (($GateRows ?? []) as $entry) { ++$count; }
            PZST_StoreConditions($id, (string) $count);';
        $form = 'return json_decode(PZST_StateConditionEditor($id, (int) ($GateRows["GateID"] ?? 0),
            (string) ($GateRows["GateOp"] ?? "="), (string) ($GateRows["GateState"] ?? "")), true, 512, JSON_THROW_ON_ERROR);';
        return [
            'type'=>'List','name'=>'GateRows','caption'=>'Bedingungen','visible'=>true,
            'add'=>true,'delete'=>true,'rowCount'=>3,'loadValuesFromConfiguration'=>false,
            'columns'=>[
                ['name'=>'GateID','caption'=>'Variable','width'=>'auto','add'=>0,'edit'=>['type'=>'SelectVariable']],
                ['name'=>'GateOp','caption'=>'Vergleich','width'=>'95px','add'=>'=','edit'=>['type'=>'ValidationTextBox']],
                ['name'=>'GateState','caption'=>'Zustand','width'=>'100px','add'=>'','edit'=>['type'=>'ValidationTextBox']],
                ['name'=>'GateValue','caption'=>'Grenzwert','width'=>'90px','add'=>'','edit'=>['type'=>'ValidationTextBox']]
            ],
            'form'=>$form,'values'=>$rows,
            'onAdd'=>$sync,'onEdit'=>$sync,'onDelete'=>$sync
        ];
    }

    public function StoreConditions(string $Rows): void
    {
        // Older open dialogs pass a JSON list instead of the count.
        $count = preg_match('/^[0-9]+$/D', $Rows) ? (int) $Rows : count(json_decode($Rows, true, 512, JSON_THROW_ON_ERROR));
        $this->UpdateFormField('GateMode', 'visible', $count > 1);
        $this->UpdateFormField('GatePanel', 'caption', 'Zusatzbedingungen · ' . $count);
    }

    public function ConditionEditor(int $Source, string $Op): string
    {
        return $this->StateConditionEditor($Source, $Op, '');
    }

    public function StateConditionEditor(int $Source, string $Op, string $State): string
    {
        $selection = ['Op'=>$Op, 'State'=>$State];
        $this->splitState($selection);
        $Op = $selection['Op'];
        $State = $selection['State'];
        $states = $this->stateChoices($Source, $State);
        $equality = in_array($Op, ['=', '!='], true);
        $change = 'PZST_GateComparisonChanged($id, (int) $GateID, (string) $GateOp, (string) ($GateState ?? ""));';
        $options = $this->choices($Source);
        if (!in_array($Op, array_column($options, 'value'), true)) {
            $options[] = ['caption'=>$Op.' (bisher)','value'=>$Op];
        }
        return json_encode([
            ['type'=>'SelectVariable','name'=>'GateID','caption'=>'Variable',
                'onChange'=>'PZST_GateVariableChanged($id, (int) $GateID);'],
            ['type'=>'Select','name'=>'GateOp','caption'=>'Vergleich','options'=>$options,
                'onChange'=>$change],
            ['type'=>'Select','name'=>'GateState','caption'=>'Zustand','options'=>$states,
                'visible'=>$equality && count($states)>1,'onChange'=>$change],
            ['type'=>'ValidationTextBox','name'=>'GateValue','caption'=>'Vergleichswert','visible'=>!$equality || $State === '']
        ], JSON_THROW_ON_ERROR);
    }

    public function GateVariableChanged(int $Source): void
    {
        $options = $this->choices($Source);
        $this->UpdateFormField('GateOp', 'options', json_encode($options));
        $this->UpdateFormField('GateOp', 'value', $options[0]['value']);
        $this->UpdateFormField('GateValue', 'value', '');
        $states = $this->stateChoices($Source);
        $this->UpdateFormField('GateState', 'options', json_encode($states));
        $this->UpdateFormField('GateState', 'value', $states[0]['value']);
        $this->GateComparisonChanged($Source, '=', $states[0]['value']);
    }

    public function GateComparisonChanged(int $Source, string $Op, string $State): void
    {
        $equality = in_array($Op, ['=', '!='], true);
        if (!$equality && $State !== '') {
            $this->UpdateFormField('GateState', 'value', '');
        } elseif ($equality && $State !== '') {
            $this->UpdateFormField('GateValue', 'value', '');
        }
        $this->UpdateFormField('GateState', 'visible', $equality && count($this->stateChoices($Source, $State)) > 1);
        $this->UpdateFormField('GateValue', 'visible', !$equality || $State === '');
    }

    public function GateOperatorChanged(string $Op): void
    {
        $this->UpdateFormField('GateValue', 'visible', $this->needsLimit($Op));
        if (!$this->needsLimit($Op)) {
            $this->UpdateFormField('GateValue', 'value', '');
        }
    }

    private function needsLimit(string $op): bool
    {
        return in_array($op, ['=', '!=', '<', '<=', '>', '>='], true);
    }

    public function RuleEditor(string $Row): string
    {
        $defaults = $this->ruleDefaults();
        $row = $this->withRecipientSelections(json_decode($Row, true, 512, JSON_THROW_ON_ERROR)) + $defaults;
        $this->restoreMessageTexts($row, $defaults);
        $this->applyGroupMode($row);
        $targets = [];
        for ($i = 1; $i <= 10; $i++) {
            $targets[] = (string) ($row['VoiceTarget'.$i] ?? '');
        }
        return $this->buildRuleForm((int) $row['Source'], (string) $row['Op'], (string) $row['BatteryMode'],
            (string) $row['Limit'], (string) $row['GroupName'], (bool) $row['AutoPush'], (bool) $row['Finish'],
            (bool) $row['ToLaMetric'], (bool) $row['ToVoiceMonkey'], json_encode($targets, JSON_THROW_ON_ERROR), json_encode($row, JSON_THROW_ON_ERROR));
    }

    // Keep the original Symcon argument count for previously opened editors.
    public function RuleForm(int $Source, string $Op, string $Mode, string $Limit, string $Group = '', bool $Push = true, bool $Finish = false, bool $Display = false, bool $Speech = false, string $Targets = '[]'): string
    {
        return $this->buildRuleForm($Source, $Op, $Mode, $Limit, $Group, $Push, $Finish, $Display, $Speech, $Targets);
    }

    private function buildRuleForm(int $Source, string $Op, string $Mode, string $Limit, string $Group = '', bool $Push = true, bool $Finish = false, bool $Display = false, bool $Speech = false, string $Targets = '[]', string $Draft = '{}'): string
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true)['elements'][0]['form'];
        $this->addCustomPacks($form);
        $draft = json_decode($Draft, true) ?: [];
        $draft['GroupName'] ??= $Group;
        $this->migrateRow($draft);
        $Group = $draft['GroupName'];
        $mail = !empty($draft['ToMail']);
        $sms = !empty($draft['ToSMS']);
        $pushover = !empty($draft['ToPushover']);
        $available = [
            'AutoPush'=>$Push || $this->hasPushTarget(),
            'ToLaMetric'=>$Display || (trim($this->ReadPropertyString('LaMetricURL')) !== '' && trim($this->ReadPropertyString('LaMetricKey')) !== ''),
            'ToMail'=>$mail || !empty($this->instanceOptions('Mail')),
            'ToSMS'=>$sms || ($this->instanceOptions('SMS') && $this->smsRecipients()),
            'ToPushover'=>$pushover || $this->pushoverConfigured()
        ];
        $selection = ['Op'=>$Op] + $draft;
        $this->splitState($selection);
        $Op = $selection['Op'];
        $state = $selection['State'] ?? '';
        $gateCount = count($this->conditions($draft));
        $options = $this->choices($Source, true, $Group === 'Fertigmelder' || $Finish);
        $automatic = $Mode !== 'Manuell' && $Mode !== '';
        if ($automatic) {
            $options = array_values(array_filter($options, static fn($item) => $item['value'] !== $Op));
            $summary = match (true) {
                $Mode === 'Batteriestufen' => 'Status bis ' . $Limit,
                str_starts_with($Mode, 'Volt') => 'Spannung (V)',
                default => 'Ladestand (%)'
            };
            $options[] = ['caption'=>$summary . ' – automatisch', 'value'=>$Op];
        } elseif (!in_array($Op, array_column($options, 'value'), true)) {
            $options[] = ['caption'=>$Op . ' (bisher)', 'value'=>$Op];
        }
        foreach ($form as &$field) {
            if ($field['name'] === 'GateMode') {
                $field['visible'] = $gateCount > 1;
            } elseif (in_array($field['name'], self::PUSHOVER_FIELDS, true)) {
                $field['visible'] = $pushover;
                if ($field['name'] === 'PushoverPriority') {
                    $field['options'] = [
                        ['caption'=>'Normal', 'value'=>0],
                        ['caption'=>'Hoch (auch während Ruhezeiten)', 'value'=>1],
                        ['caption'=>'Leise (ohne Ton)', 'value'=>-1],
                        ['caption'=>'Still (nur in der App)', 'value'=>-2]
                    ];
                } elseif ($field['name'] === 'PushoverSound') {
                    $field['options'] = [['caption'=>'App-Standard','value'=>'']];
                    foreach (self::PUSHOVER_SOUNDS as $sound => $label) {
                        $field['options'][] = ['caption'=>$label, 'value'=>$sound];
                    }
                }
            } elseif (in_array($field['name'], ['SMSText','SMSClear'], true)) {
                $field['visible'] = $sms;
            } elseif (in_array($field['name'], ['MailSubject','MailText','MailClear'], true)) {
                $field['visible'] = $mail;
            } elseif (in_array($field['name'], self::PUSH_FIELDS, true)) {
                $field['visible'] = $Push;
            } elseif ($field['name'] === 'DisplayIcon') {
                $field['visible'] = $Display;
                $field['options'] = $this->iconOptions($draft + ['GroupName'=>$Group,'Source'=>$Source,'Finish'=>$Finish,'Op'=>$Op]);
            } elseif (in_array($field['name'], ['DisplayIconID','IconGallery'], true)) {
                $field['visible'] = $Display && ($draft['DisplayIcon'] ?? '') === 'custom';
            } elseif (in_array($field['name'], ['DisplayCycles','DisplaySound','DisplayText','DisplayClear'], true)) {
                $field['visible'] = $Display;
                if ($field['name'] === 'DisplaySound') {
                    foreach (self::displaySounds() as $id => $label) {
                        $field['options'][] = ['caption'=>$label, 'value'=>$id];
                    }
                }
            } elseif (in_array($field['name'], ['SpeechText','SpeechClear'], true)) {
                $field['visible'] = $Speech;
            }
            if (isset($available[$field['name']])) {
                $field['visible'] = $available[$field['name']];
            }
            if ($field['name'] === 'ToVoiceMonkey') {
                $devices = $this->speakerOptions();
                $field['visible'] = $Speech || ($devices && trim($this->ReadPropertyString('VoiceToken')) !== '' && trim($this->ReadPropertyString('VoiceURL')) !== '');
                $selected = json_decode($Targets, true) ?: [];
                $extra = $this->speakerCheckboxes($devices, $selected, $Speech);
            }
            if ($field['name'] === 'CustomGroup') {
                $field['visible'] = $Group === 'Eigene Gruppe';
            }
            if ($field['name'] === 'GroupName') {
                $custom = array_pop($field['options']);
                $names = [$Group];
                foreach (json_decode($this->ReadPropertyString('Rules'), true) ?? [] as $row) {
                    $name = $this->groupName($row);
                    if (!in_array($name, self::OLD_SENSOR_GROUPS, true)) {
                        $names[] = $name;
                    }
                }
                foreach (array_unique($names) as $name) {
                    if ($name !== '' && $name !== 'Eigene Gruppe' && !in_array($name, array_column($field['options'], 'value'), true)) {
                        $field['options'][] = ['caption'=>$name, 'value'=>$name];
                    }
                }
                $field['options'][] = $custom;
            }
            if ($field['name'] === 'State') {
                $field['options'] = $this->stateChoices($Source, $state);
            }
            if ($field['name'] === 'Op') {
                $field['options'] = $options;
            }
            if ($field['name'] === 'FinishMinutes') {
                $field['visible'] = ($Group === 'Fertigmelder' || $Finish) && in_array($Op, ['<','<='], true);
            }
            if ($field['name'] === 'Limit') {
                $field['visible'] = !$automatic && $this->needsLimit($Op);
            }
        }
        unset($field);
        $layout = $this->criteria($Source, $Finish ? 'Fertigmelder' : $Group, $Mode, $Op, $state);
        foreach ($form as &$input) {
            $input = ($layout[$input['name']] ?? []) + $input;
        }
        unset($input);
        $order = array_flip(['Enabled','Source','GateMode','DeviceLabel','GroupName','Priority','CustomGroup','SensorKind',
            'BatteryMode','CellType','Op','State','Limit','StageEmpty','FinishMinutes','Finish','IntervalMinutes']);
        usort($form, static fn($a, $b) => ($order[$a['name']] ?? 99) <=> ($order[$b['name']] ?? 99));
        $position = array_search('ToVoiceMonkey', array_column($form, 'name'), true);
        array_splice($form, $position + 1, 0, $extra);
        $position = array_search('ToMail', array_column($form, 'name'), true);
        array_splice($form, $position + 1, 0, $this->recipientCheckboxes('Mail', $draft, $mail));
        $position = array_search('ToSMS', array_column($form, 'name'), true);
        array_splice($form, $position + 1, 0, [
            ['type'=>'Select','name'=>'SMSGateway','caption'=>'SMS-Instanz','visible'=>$sms,
                'options'=>$this->gatewayOptions($draft)],
            ...$this->recipientCheckboxes('SMS', $draft, $sms)
        ]);
        $position = array_search('ToPushover', array_column($form, 'name'), true);
        array_splice($form, $position + 1, 0, $this->recipientCheckboxes('Pushover', $draft, $pushover));
        $buttons = [
            'Clear'=>['Push', 'Push testen', $Push, 'Testnachricht an die gespeicherten Ziel-Visus senden?'],
            'DisplayClear'=>['Display', 'LaMetric testen', $Display, 'Testnachricht auf LaMetric anzeigen?'],
            'SpeechClear'=>['Speech', 'Testansage senden', $Speech, 'Testansage an die in diesem Melder ausgewählten Lautsprecher senden?'],
            'MailClear'=>['Mail','E-Mail testen',$mail,'Testmail über die hier eingeschalteten SMTP-Instanzen senden?'],
            'SMSClear'=>['SMS','SMS testen',$sms,'Kostenpflichtige Test-SMS an alle hier eingeschalteten Empfänger senden?'],
            'PushoverClear'=>['Pushover','Pushover testen',$pushover,'Testnachricht an die hier ausgewählten Pushover-Konten und Gruppen senden?']
        ];
        $initial = $draft;
        $initial += ['Source'=>$Source, 'Op'=>$Op, 'State'=>$state, 'BatteryMode'=>$Mode, 'Limit'=>$Limit, 'GroupName'=>$Group,
            'Finish'=>$Finish,'AutoPush'=>$Push,'ToLaMetric'=>$Display,'ToVoiceMonkey'=>$Speech,'ToMail'=>$mail,'ToSMS'=>$sms,'ToPushover'=>$pushover];
        foreach (json_decode($Targets, true) ?: [] as $index => $speaker) {
            $initial['VoiceTarget'.($index + 1)] = $speaker;
        }
        $preview = $this->previewData($initial);
        // A dialog event can omit hidden or unchanged inputs. Keep the open row
        // as fallback, including its source, while respecting empty edits.
        $inputs = $values = [];
        foreach ($this->ruleDefaults() as $name => $default) {
            $values[] = var_export($name, true) . ' => $' . $name . ' ?? ' . var_export($initial[$name] ?? $default, true);
            if (in_array($name, ['Enabled','Sound'], true)) {
                continue;
            }
            $inputs[] = "'" . $name . "'=>\$" . $name . '??' . var_export($initial[$name] ?? $default, true);
        }
        $result = [];
        foreach ($form as $field) {
            if (in_array($field['name'], ['Source','DeviceLabel','Op','State','Limit','GroupName','CustomGroup','Priority','Title','Body','Clear',
                'DisplayIcon','DisplayIconID','DisplayText','DisplayClear','SpeechText','SpeechClear','BatteryMode','StageEmpty','CellType','FinishMinutes','SensorKind',
                'AutoPush','ToLaMetric','ToVoiceMonkey','ToMail','MailSubject','MailText','MailClear','ToSMS','SMSText','SMSClear','ToPushover',...self::PUSHOVER_FIELDS], true)) {
                $event = $field['name'];
                $callback = in_array($event, ['Source','GroupName','Op'], true) ? '' : ($field['onChange'] ?? '');
                $field['onChange'] = $callback . ' PZST_UpdatePreview($id, json_encode(["_field"=>"' . $event . '",'
                    . implode(',', $inputs) . '], JSON_THROW_ON_ERROR));';
            }
            $result[] = $field;
            foreach (self::PREVIEW_CHANNELS as $channel => [$enabled, $body]) {
                if ($field['name'] !== $body) {
                    continue;
                }
                $label = ['type'=>'Label', 'name'=>'Preview'.$channel, 'visible'=>(bool) $initial[$enabled],
                    'caption'=>$preview['Preview'.$channel]];
                if ($channel === 'Display') {
                    [$image, $label['caption']] = $this->displayPreview($initial, $label['caption']);
                    $result[] = ['type'=>'RowLayout','name'=>'PreviewDisplayRow','visible'=>(bool) $initial[$enabled],
                        'items'=>[
                            ['type'=>'Image','name'=>'DisplayPreviewImage','width'=>'40px','visible'=>$image !== '',
                                'image'=>$image ?: 'data:image/png;base64,' . self::DISPLAY_ICONS['info'][1]],
                            $label
                        ]];
                } else {
                    $result[] = $label;
                }
                $result[] = ['type'=>'ExpansionPanel','name'=>'Placeholders'.$channel,
                    'caption'=>'Verfügbare Platzhalter','expanded'=>false,'visible'=>(bool) $initial[$enabled],
                    'items'=>[['type'=>'Label','name'=>'Examples'.$channel,'caption'=>$preview['Examples'.$channel]]]];
            }
            if (isset($buttons[$field['name']])) {
                [$channel, $caption, $visible, $confirm] = $buttons[$field['name']];
                $result[] = ['type'=>'Button', 'name'=>'Test'.$channel, 'caption'=>$caption,
                    'visible'=>$visible, 'confirm'=>$confirm,
                    'onClick'=>'$testRow = [' . implode(', ', $values) . ']; ' .
                        $this->testSelectionScript($channel, $form) .
                        'echo PZST_TestChannel($id, "' . $channel . '", json_encode($testRow, JSON_THROW_ON_ERROR));'];
                $result[] = ['type'=>'Label','name'=>'ClearPreview'.$channel,
                    'visible'=>$visible && isset($preview['ClearPreview'.$channel]),
                    'caption'=>$preview['ClearPreview'.$channel] ?? ''];
            }
        }
        $start = array_search('GateMode', array_column($result, 'name'), true);
        $items = [$this->gateList($draft), $result[$start]];
        array_splice($result, $start, 1, [[
            'type'=>'ExpansionPanel', 'name'=>'GatePanel', 'caption'=>'Zusatzbedingungen · ' . $gateCount,
            'expanded'=>false, 'items'=>$items
        ]]);
        return json_encode($this->channelPanels($result, $initial));
    }

    // Read the current switches even when their onChange has not updated the hidden selection yet.
    private function testSelectionScript(string $channel, array $form): string
    {
        $prefix = match ($channel) {
            'Speech'=>'Speaker', 'Mail'=>'MailInstance', 'SMS'=>'SMSInstance', 'Pushover'=>'PushoverInstance', default=>''
        };
        if ($prefix === '') {
            return '';
        }
        $panel = $channel === 'Speech' ? 'SpeakerChoices' : $channel . 'Choices';
        $boxes = array_column($form, null, 'name')[$panel]['items'] ?? [];
        $script = '$checked = []; ';
        foreach ($boxes as $box) {
            if ($box['type'] !== 'CheckBox') {
                continue;
            }
            $name = $box['name'];
            $key = substr($name, strlen($prefix));
            $id = match ($channel) {
                'Speech'=>hex2bin($key), 'Mail'=>(int) $key, default=>$key
            };
            $script .= 'if (isset($' . $name . ')) { $checked[' . var_export($id, true) . '] = (bool) $' . $name . '; } ';
        }
        return $script . '$testRow["_checked"] = $checked; ';
    }

    private function channelPanels(array $fields, array $row): array
    {
        $result = [];
        $switches = array_flip(array_map(static fn($config) => $config[0], self::PREVIEW_CHANNELS));
        $channel = null;
        foreach ($fields as $field) {
            $name = $field['name'];
            if (isset($switches[$name])) {
                $channel = $switches[$name];
                $panel = [
                    'type'=>'ExpansionPanel', 'name'=>'Channel'.$channel,
                    'caption'=>$this->channelCaption($channel, $row),
                    'expanded'=>false, 'visible'=>$field['visible'] ?? true, 'items'=>[]
                ];
            }
            if ($channel === null) {
                $result[] = $field;
                continue;
            }
            $panel['items'][] = $field;
            if ($name === 'ClearPreview'.$channel) {
                $result[] = $panel;
                $channel = null;
            }
        }
        return $result;
    }

    private function channelCaption(string $channel, array $row): string
    {
        $name = ['Push'=>'Push','Display'=>'LaMetric','Speech'=>'Voice Monkey','Mail'=>'E-Mail','SMS'=>'SMS','Pushover'=>'Pushover'][$channel];
        if (empty($row[self::PREVIEW_CHANNELS[$channel][0]])) {
            return $name . ' · Aus';
        }
        $title = $name . ' · Aktiv';
        if ($channel === 'Pushover' && !$this->pushoverConfigured()) {
            return $title . ' · Einrichtung prüfen';
        }
        if ($channel === 'Display') {
            return trim($this->ReadPropertyString('LaMetricURL')) !== '' && trim($this->ReadPropertyString('LaMetricKey')) !== ''
                ? $title : $title . ' · Einrichtung prüfen';
        }
        if ($channel === 'Push') {
            $ids = $this->enabledIDs('Visu');
            $count = count(array_filter($ids, fn($id) => in_array($this->channel((int) $id), ['VISU','WFC'], true)));
            if ($count !== count($ids)) {
                return $title . ' · Auswahl prüfen';
            }
            return $title . ' · ' . ($count ? $count . ($count === 1 ? ' Visu' : ' Visus') : 'Keine Auswahl');
        }
        if ($channel === 'Speech') {
            $selected = [];
            for ($i = 1; $i <= 10; $i++) {
                $id = (string) ($row['VoiceTarget'.$i] ?? '');
                if ($id !== '') {
                    $selected[] = $id;
                }
            }
            $targets = $this->speakerOptions();
        } else {
            $selected = json_decode($row[$channel.'Selection'] ?? '[]', true) ?: [];
            $targets = $this->recipientOptions($channel);
        }
        $selected = array_unique($selected);
        $count = count(array_intersect($selected, array_keys($targets)));
        $unit = match ($channel) {
            'Speech'=>'Lautsprecher',
            'Mail'=>$count === 1 ? 'SMTP-Instanz' : 'SMTP-Instanzen',
            default=>'Empfänger'
        };
        $detail = $count ? $count . ' ' . $unit : 'Keine Auswahl';
        if (count($selected) > $count) {
            $detail = ($count ? $detail . ' · ' : '') . 'Auswahl prüfen';
        }
        return $title . ' · ' . $detail;
    }

    private const PREVIEW_CHANNELS = [
        'Push'=>['AutoPush','Body','Clear',0],
        'Display'=>['ToLaMetric','DisplayText','DisplayClear',self::DISPLAY],
        'Speech'=>['ToVoiceMonkey','SpeechText','SpeechClear',self::SPEECH],
        'Mail'=>['ToMail','MailText','MailClear',self::MAIL],
        'SMS'=>['ToSMS','SMSText','SMSClear',self::SMS],
        'Pushover'=>['ToPushover','PushoverText','PushoverClear',self::PUSHOVER]
    ];

    // Keep dynamic templates in the rule. Only the preview contains the current reading.
    private function restoreMessageTexts(array &$row, array $defaults): array
    {
        $restored = [];
        foreach (self::PREVIEW_CHANNELS as [, $field]) {
            if (array_key_exists($field, $row) && trim((string) $row[$field]) === '') {
                $restored[$field] = $row[$field] = $defaults[$field];
            }
        }
        return $restored;
    }

    public function RefreshMessages(string $Rows): void
    {
        $defaults = $this->ruleDefaults();
        foreach (json_decode($Rows, true, 512, JSON_THROW_ON_ERROR) as $index => $row) {
            foreach ($this->restoreMessageTexts($row, $defaults) as $field => $template) {
                $this->UpdateFormField('Rules', 'values.' . $index . '.' . $field, $template);
            }
            $group = $this->groupName($row);
            if (($row['GroupPreview'] ?? '') !== $group) {
                $this->UpdateFormField('Rules', 'values.' . $index . '.GroupPreview', $group);
            }
            $channels = $this->channelPreview($row + $defaults);
            if (($row['ChannelPreview'] ?? '') !== $channels) {
                $this->UpdateFormField('Rules', 'values.' . $index . '.ChannelPreview', $channels);
            }
            $text = $this->listMessage($row + $defaults);
            if (($row['MessagePreview'] ?? '') !== $text) {
                $this->UpdateFormField('Rules', 'values.' . $index . '.MessagePreview', $text);
            }
        }
    }

    private function channelPreview(array $row): string
    {
        $channels = [];
        foreach (['AutoPush'=>'Push', 'ToLaMetric'=>'LaMetric', 'ToVoiceMonkey'=>'Voice Monkey', 'ToMail'=>'E-Mail', 'ToSMS'=>'SMS', 'ToPushover'=>'Pushover'] as $field => $label) {
            if ($row[$field]) {
                $channels[] = $label;
            }
        }
        return $channels ? implode(' · ', $channels) : ($this->groupName($row) === '' ? 'Keine Ausgabe' : 'Nur Kachel');
    }

    private function listMessage(array $row): string
    {
        $data = $this->previewData($row, true);
        return trim(preg_replace('/\s*\R\s*/u', ' · ', $data['ListText'] ?? $data['PreviewPush']));
    }

    private function previewData(array $row, bool $listOnly = false): array
    {
        $r = $row;
        if (!$listOnly) {
            $defaults = $this->ruleDefaults();
            $r += $defaults;
            $this->restoreMessageTexts($r, $defaults);
        }
        $id = (int) $r['Source'];
        $data = [];
        $hint = 'Bitte eine Variable auswählen.';
        try {
            if ($id && IPS_VariableExists($id)) {
                $hint = 'Noch kein Messwert vorhanden.';
                $value = GetValue($id);
                if ($value !== null && (IPS_GetVariable($id)['VariableUpdated'] ?? 1) > 0) {
                    $this->migrateRow($r);
                    $r['GroupName'] = $this->groupName($r);
                    $this->applyGroupMode($r);
                    $r['Finish'] = $r['GroupName'] === 'Fertigmelder' || $r['Finish'];
                    $this->normalizeStatus($r);
                    if ($this->missingVoltageGroup($r)) {
                        foreach (self::PREVIEW_CHANNELS as $channel => $_) {
                            $data['Preview'.$channel] = $data['Examples'.$channel] = 'Bitte Gesamt-Nennspannung auswählen';
                        }
                        return $data;
                    }
                    if (($this->condition($r, $value)[1] ?? false)) {
                        $r['Priority'] = 'Alarm';
                    }
                    if ($listOnly) {
                        $r['Target'] = 0;
                        foreach (self::PREVIEW_CHANNELS as [$switch, , , $target]) {
                            if (!empty($r[$switch])) {
                                $r['Target'] = $target;
                                break;
                            }
                        }
                        [, $text, , $external] = $this->renderOutput($r, $r['Body'], $value, false);
                        return ['ListText'=>$r['Target'] === 0 ? $text : $external];
                    }
                    foreach (self::PREVIEW_CHANNELS as $channel => [$enabled, $field, $clear, $target]) {
                        $r['Target'] = $target;
                        [, $text, $title, $output, $tokens] = $this->renderOutput($r, $r['Body'], $value, false);
                        $caption = $target === 0 ? $title . PHP_EOL . $text : (in_array($target, [self::MAIL, self::PUSHOVER], true) ? $title . PHP_EOL . $output : $output);
                        $data['Preview'.$channel] = 'Vorschau · ' . $caption;
                        if (trim($r[$clear]) !== '') {
                            [, $resolved, $heading, $external] = $this->renderOutput($r, $r[$clear], $value, true);
                            $data['ClearPreview'.$channel] = 'Entwarnung mit aktuellem Wert · ' .
                                ($target === 0 ? $heading . PHP_EOL . $resolved : $external);
                        }
                        $lines = [];
                        foreach ($tokens as $key => $content) {
                            $lines[] = $key . ' → ' . str_replace(["\r","\n"], ['',' · '], $content);
                        }
                        $data['Examples'.$channel] = implode(PHP_EOL, $lines);
                    }
                    return $data;
                }
            }
        } catch (Throwable $e) {
            $hint = 'Variable und Einstellungen für die Vorschau prüfen.';
        }
        foreach (self::PREVIEW_CHANNELS as $channel => $_) {
            $data['Preview'.$channel] = $data['Examples'.$channel] = $hint;
        }
        return $data;
    }

    private function updateCriteria(array &$row, string $field): void
    {
        $source = (int) $row['Source'];
        $changes = [];
        if ($field === 'Source' || $field === 'GroupName') {
            $interval = $row['GroupName'] === 'Intervallmeldungen';
            $draft = $interval ? [] : $this->sourceDefaults($source);
            $changes['Finish'] = false;
            $group = $field === 'Source' ? ($draft['GroupName'] ?? $row['GroupName']) : $row['GroupName'];
            $options = $this->choices($source, true, $group === 'Fertigmelder');
            if ($interval && !in_array('Intervall', array_column($options, 'value'), true)) {
                $options[] = ['caption'=>'Intervall', 'value'=>'Intervall'];
            }
            $this->UpdateFormField('Op', 'options', json_encode($options));
            if ($field === 'Source') {
                $changes['Op'] = $options[0]['value'];
                $changes['Limit'] = '';
                if ($draft) {
                    foreach (['GroupName','AutoPush','Priority','Sound'] as $key) {
                        $changes[$key] = $draft[$key] ?? 'bell';
                    }
                    $this->PushChanged($draft['AutoPush'], $row['ToLaMetric'], $row['ToVoiceMonkey']);
                }
            }
            $group = $changes['GroupName'] ?? $row['GroupName'];
            if ($field === 'GroupName' && $group === 'Hinweise') {
                $changes['Priority'] = 'Info';
            }
            $changes['BatteryMode'] = 'Manuell';
            $changes['CellType'] = 'Unknown';
            $changes['StageEmpty'] = '';
            if ($interval) {
                $changes['Op'] = 'Intervall';
                $changes['Limit'] = '';
                $changes['SensorKind'] = 'Messwert';
            } elseif ($field === 'GroupName' && in_array($row['Op'], ['Intervall','100 %'], true)) {
                $changes['Op'] = $options[0]['value'];
                $changes['Limit'] = '';
            }
            if ($draft && $draft['GroupName'] === $group) {
                foreach (['BatteryMode','CellType','StageEmpty','SensorKind','Op','Limit'] as $key) {
                    if (isset($draft[$key])) {
                        $changes[$key] = $draft[$key];
                    }
                }
            } elseif ($group === 'Warnmeldungen' && $field === 'Source') {
                $changes['SensorKind'] = 'Messwert';
            }
        }
        if ($field === 'BatteryMode' || isset($changes['BatteryMode'])) {
            $mode = $changes['BatteryMode'] ?? $row['BatteryMode'];
            if ($mode === 'Volt' && ($changes['CellType'] ?? $row['CellType']) === 'Unknown'
                && $source && IPS_VariableExists($source)) {
                [$changes['CellType']] = $this->voltageGroup(IPS_GetLocation($source), (float) GetValue($source), $source);
            }
            if ($mode === 'Batteriestufen') {
                $changes['Op'] = '<=';
                $changes['Limit'] = $changes['Limit'] ?? '1';
                $changes['StageEmpty'] = ($changes['StageEmpty'] ?? '') ?: '0';
            } elseif ($mode !== 'Manuell') {
                $changes['Op'] = '<';
            } elseif ($field === 'BatteryMode') {
                $this->UpdateFormField('Op', 'options', json_encode($this->choices($source, true)));
            }
        }
        if ($field === 'Source' || $field === 'GroupName') {
            $states = $this->stateChoices($source);
            if ($field === 'Source') {
                $changes['State'] = $states[0]['value'];
            }
            $selectedState = $this->splitState($changes);
            if (!$selectedState && isset($changes['Op']) && ($draft || $changes['Op'] !== '=')) {
                $changes['State'] = '';
            }
            $this->UpdateFormField('State', 'options', json_encode($states));
        }
        if ($field === 'Op' && $row['Op'] === '100 %') {
            $changes['Limit'] = '';
        }
        if ($field === 'Op' && !in_array($row['Op'], ['=', '!='], true)) {
            $changes['State'] = '';
        }
        if ($field === 'State' && $row['State'] !== '') {
            $changes['Limit'] = '';
        }
        foreach ($changes as $key => $value) {
            if ($row[$key] !== $value) {
                $this->UpdateFormField($key, 'value', $value);
                $row[$key] = $value;
            }
        }
        foreach ($this->criteria($source, $row['GroupName'], $row['BatteryMode'], $row['Op'], $row['State']) as $key => $properties) {
            foreach ($properties as $property => $value) {
                $this->UpdateFormField($key, $property, $value);
            }
        }
    }

    public function UpdatePreview(string $Row): void
    {
        $defaults = $this->ruleDefaults();
        $row = $this->withRecipientSelections(json_decode($Row, true, 512, JSON_THROW_ON_ERROR)) + $defaults;
        $field = $row['_field'] ?? '';
        $restored = $this->restoreMessageTexts($row, $defaults);
        if (isset($restored[$field])) {
            $this->UpdateFormField($field, 'value', $restored[$field]);
        }
        if (in_array($field, ['Source','GroupName','Op','State','BatteryMode','SensorKind'], true)) {
            $this->updateCriteria($row, $field);
        }
        if (in_array($field, ['Source','GroupName','CustomGroup','SensorKind','DeviceLabel','Op'], true)) {
            $this->UpdateFormField('DisplayIcon', 'options', json_encode($this->iconOptions($row), JSON_THROW_ON_ERROR));
        }
        if (in_array($field, ['ToLaMetric','DisplayIcon'], true)) {
            foreach (['DisplayIconID','IconGallery'] as $name) {
                $this->UpdateFormField($name, 'visible', $row['ToLaMetric'] && $row['DisplayIcon'] === 'custom');
            }
        }
        if ($field === 'ToPushover') {
            foreach (['PushoverChoices',...self::PUSHOVER_FIELDS,'TestPushover','PreviewPushover','PlaceholdersPushover'] as $name) {
                $this->UpdateFormField($name, 'visible', (bool) $row['ToPushover']);
            }
        }
        if ($field === 'ToSMS') {
            foreach (['SMSGateway','SMSChoices','SMSText','SMSClear','TestSMS','PreviewSMS','PlaceholdersSMS'] as $name) {
                $this->UpdateFormField($name, 'visible', (bool) $row['ToSMS']);
            }
        }
        if ($field === 'ToMail') {
            foreach (['MailChoices','MailSubject','MailText','MailClear','TestMail','PreviewMail','PlaceholdersMail'] as $name) {
                $this->UpdateFormField($name, 'visible', (bool) $row['ToMail']);
            }
        }
        $data = $this->previewData($row);
        [$image, $data['PreviewDisplay']] = $this->displayPreview($row, $data['PreviewDisplay']);
        if ($image !== '') {
            $this->UpdateFormField('DisplayPreviewImage', 'image', $image);
        }
        $this->UpdateFormField('DisplayPreviewImage', 'visible', $image !== '');
        foreach (self::PREVIEW_CHANNELS as $channel => [$enabled]) {
            if ($field === $enabled || ($field === 'Source' && $channel === 'Push')) {
                $this->UpdateFormField('Channel'.$channel, 'caption', $this->channelCaption($channel, $row));
            }
            foreach (['Preview','Examples','ClearPreview'] as $prefix) {
                $name = $prefix.$channel;
                $this->UpdateFormField($name, 'caption', $data[$name] ?? '');
            }
            $this->UpdateFormField('ClearPreview'.$channel, 'visible', $row[$enabled] && isset($data['ClearPreview'.$channel]));
        }
    }

    private function withRecipientSelections(array $row): array
    {
        // Older rules used the single global key. Never default to every account.
        if (!empty($row['ToPushover']) && !isset($row['PushoverSelection'])) {
            $legacy = trim($this->ReadPropertyString('PushoverUser'));
            $row['PushoverSelection'] = json_encode($legacy === '' ? [] : [$this->pushoverID($legacy)]);
        }
        if (!empty($row['ToMail']) && !isset($row['MailSelection'])) {
            $row['MailSelection'] = json_encode($this->enabledIDs('Mail'));
        }
        return $row;
    }

    private const CHANNEL_INSTANCES = [
        'Mail'=>['MailTargets', '{375EAF21-35EF-4BC4-83B3-C780FD8BD88A}'],
        'SMS'=>['SMSTargets', '{96102E00-FD8C-4DD3-A3C2-376A44895AB1}'],
        'Visu'=>['Targets', '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}', '{3565B1F2-8F7B-4311-A4B6-1BF1D868F39E}']
    ];

    private function enabledIDs(string $kind): array
    {
        $rows = json_decode($this->ReadPropertyString(self::CHANNEL_INSTANCES[$kind][0]), true) ?: [];
        if ($kind === 'SMS' && !$rows && ($legacy = $this->ReadPropertyInteger('SMSInstance'))) {
            return [$legacy];
        }
        $ids = [];
        foreach ($rows as $row) {
            // Older lists only contained enabled instances.
            $id = (int) ($row[$kind.'ID'] ?? 0);
            if ($id > 0 && ($row['Selected'] ?? true)) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    private function instanceRows(string $kind): array
    {
        $enabled = $this->enabledIDs($kind);
        $available = [];
        foreach (array_slice(self::CHANNEL_INSTANCES[$kind], 1) as $module) {
            foreach (IPS_GetInstanceListByModuleID($module) as $id) {
                $available[$id] = IPS_GetName($id);
            }
        }
        natcasesort($available);
        $rows = [];
        foreach ($available + array_fill_keys($enabled, 'Nicht verfügbar') as $id => $name) {
            $rows[] = [$kind.'ID'=>$id, 'Selected'=>in_array($id, $enabled, true), $kind.'Name'=>$name];
        }
        return $rows;
    }

    private function hasPushTarget(): bool
    {
        foreach ($this->enabledIDs('Visu') as $id) {
            if (in_array($this->channel($id), ['VISU','WFC'], true)) {
                return true;
            }
        }
        return false;
    }

    private function instanceOptions(string $kind): array
    {
        $options = [];
        foreach ($this->enabledIDs($kind) as $id) {
            if ($this->channel($id) === ($kind === 'Mail' ? 'SMTP' : 'SMS')) {
                $options[$id] = IPS_GetName($id).' (#'.$id.')';
            }
        }
        return $options;
    }

    private function gatewayOptions(array $row): array
    {
        $gateways = $this->instanceOptions('SMS');
        $id = (int) ($row['SMSGateway'] ?? 0);
        if ($id && !isset($gateways[$id])) {
            $gateways[$id] = 'Nicht verfügbar (#'.$id.')';
        }
        $options = [['value'=>0,'caption'=>$this->smsGateway([]) ? 'Automatisch · '.reset($gateways) : 'Instanz wählen']];
        foreach ($gateways as $key => $name) {
            $options[] = ['value'=>$key,'caption'=>$name];
        }
        return $options;
    }

    private function smsGateway(array $row): int
    {
        $ids = $this->enabledIDs('SMS');
        $id = (int) ($row['SMSGateway'] ?? 0);
        if (!$id && count($ids) === 1) {
            $id = $ids[0];
        }
        return in_array($id, $ids, true) && $this->channel($id) === 'SMS' ? $id : 0;
    }

    private function recipientErrors(): string
    {
        $errors = [];
        $this->smsRecipients($errors);
        $this->pushoverRecipients($errors);
        return implode(PHP_EOL, $errors);
    }

    private function smsRecipients(?array &$errors = null): array
    {
        $result = [];
        foreach (json_decode($this->ReadPropertyString('SMSRecipients'), true) ?: [] as $index => $row) {
            if (!array_key_exists('Number', $row)) {
                continue;
            }
            $number = preg_replace('/[\s().-]+/', '', (string) ($row['Number'] ?? ''));
            $number = preg_replace('/^00/', '+', $number);
            if (!preg_match('/^\+[1-9][0-9]{6,14}$/D', $number)) {
                $errors[] = 'SMS-Empfänger ' . ($index + 1) . ' – Mobilnummer mit Ländervorwahl prüfen.';
                continue;
            }
            // A changed number must be explicitly selected again, even if the name is unchanged.
            $key = hash('sha256', $number);
            if (isset($result[$key])) {
                $errors[] = 'SMS-Empfänger ' . ($index + 1) . ' – Nummer bereits vorhanden, wird nur einmal verwendet.';
                continue;
            }
            $label = trim((string) ($row['Recipient'] ?? '')) ?: 'Mobil';
            $result[$key] = ['number'=>$number, 'caption'=>$label.' (…'.substr($number, -4).')'];
        }
        return $result;
    }

    private function recipientCheckboxes(string $channel, array $draft, bool $visible): array
    {
        $chosen = json_decode($draft[$channel.'Selection'] ?? '[]', true) ?: [];
        $boxes = [];
        $args = [];
        $options = $this->recipientOptions($channel);
        foreach ($options as $id => $caption) {
            $name = $channel.'Instance'.$id;
            $checked = in_array($id, $chosen, true);
            $boxes[] = ['type'=>'CheckBox','name'=>$name,'caption'=>$caption,'value'=>$checked];
            $args[] = 'if ($'.$name.' ?? '.var_export($checked, true).') { $ids[] = '.var_export($id, true).'; }';
        }
        $change = '$ids = []; '.implode(' ', $args).' PZST_'.$channel.'Changed($id, json_encode($ids));';
        foreach ($boxes as &$box) {
            $box['onChange'] = $change;
        }
        unset($box);
        if (!$boxes) {
            $boxes[] = ['type'=>'Label','caption'=>match ($channel) {
                'SMS'=>'Unter Nachrichtenkanäle → SMS gültige Empfänger mit Ländervorwahl eintragen und übernehmen.',
                'Pushover'=>'Unter Nachrichtenkanäle → Pushover Konten eintragen und übernehmen.',
                default=>'Unter Nachrichtenkanäle → E-Mail (SMTP) Instanzen aktivieren und übernehmen.'
            }];
        }
        return [
            ['type'=>'ValidationTextBox','name'=>$channel.'Selection','visible'=>false],
            ['type'=>'ColumnLayout','name'=>$channel.'Choices','visible'=>$visible,'items'=>$boxes]
        ];
    }

    private function recipientOptions(string $channel): array
    {
        if ($channel === 'Mail') {
            return $this->instanceOptions('Mail');
        }
        $entries = $channel === 'Pushover' ? $this->pushoverRecipients() : $this->smsRecipients();
        return array_map(static fn($entry) => $entry['caption'], $entries);
    }

    public function PushoverChanged(string $Targets): void
    {
        $this->UpdateFormField('PushoverSelection', 'value', $Targets);
        $this->UpdateFormField('ChannelPushover', 'caption', $this->channelCaption('Pushover', ['ToPushover'=>true, 'PushoverSelection'=>$Targets]));
    }

    public function SMSChanged(string $Targets): void
    {
        $this->UpdateFormField('SMSSelection', 'value', $Targets);
        $this->UpdateFormField('ChannelSMS', 'caption', $this->channelCaption('SMS', ['ToSMS'=>true, 'SMSSelection'=>$Targets]));
    }

    public function MailChanged(string $Targets): void
    {
        $this->UpdateFormField('MailSelection', 'value', $Targets);
        $this->UpdateFormField('ChannelMail', 'caption', $this->channelCaption('Mail', ['ToMail'=>true, 'MailSelection'=>$Targets]));
    }

    private function speakerOptions(): array
    {
        $options = [];
        foreach (json_decode($this->ReadPropertyString('VoiceSpeakers'), true) ?: [] as $row) {
            $id = trim((string) ($row['DeviceID'] ?? ''));
            if ($id !== '') {
                $options[$id] = ['caption'=>trim($row['Speaker'] ?? '') ?: $id, 'value'=>$id];
            }
        }
        return $options;
    }

    private function speakerCheckboxes(array $devices, array $selected, bool $visible): array
    {
        $fields = [];
        for ($i = 1; $i <= 10; $i++) {
            $fields[] = ['name'=>'VoiceTarget'.$i, 'type'=>'ValidationTextBox', 'visible'=>false];
        }
        if (empty($selected[0])) {
            $selected = [];
        }
        foreach ($selected as $id) {
            if ($id !== '') {
                $devices[$id] ??= ['caption'=>$id.' (nicht verfügbar)', 'value'=>$id];
            }
        }
        $boxes = $devices ? [] : [['type'=>'Label','caption'=>'Bitte unter Voice Monkey die Lautsprecher laden und übernehmen.']];
        $args = [];
        foreach ($devices as $option) {
            $id = $option['value'];
            $name = 'Speaker'.bin2hex($id);
            $args[] = 'if (!empty($'.$name.')) { $ids[] = hex2bin("'.bin2hex($id).'"); }';
            $boxes[] = ['type'=>'CheckBox', 'name'=>$name, 'caption'=>$option['caption'],
                'value'=>in_array($id, $selected, true)];
        }
        $change = '$ids = []; '.implode(' ', $args).' PZST_SpeakerChanged($id, json_encode($ids));';
        foreach ($boxes as &$box) {
            if ($box['type'] === 'CheckBox') {
                $box['onChange'] = $change;
            }
        }
        $fields[] = ['type'=>'ColumnLayout','name'=>'SpeakerChoices','visible'=>$visible,'items'=>$boxes];
        return $fields;
    }

    public function SpeakerChanged(string $Targets): void
    {
        $ids = array_values(array_unique(json_decode($Targets, true, 512, JSON_THROW_ON_ERROR)));
        if (count($ids) > 10) {
            $this->UpdateFormField('Speaker'.bin2hex($ids[10]), 'value', false);
            array_splice($ids, 10);
            echo 'Maximal zehn Lautsprecher pro Melder.';
        }
        $selection = ['ToVoiceMonkey'=>true];
        for ($i = 1; $i <= 10; $i++) {
            $selection['VoiceTarget'.$i] = $ids[$i-1] ?? '';
            $this->UpdateFormField('VoiceTarget'.$i, 'value', $selection['VoiceTarget'.$i]);
        }
        $this->UpdateFormField('ChannelSpeech', 'caption', $this->channelCaption('Speech', $selection));
    }

    private function sourceDefaults(int $Source): array
    {
        if (!$Source || !IPS_VariableExists($Source)) {
            return [];
        }
        $v = IPS_GetVariable($Source);
        $v['VariableID'] = $Source;
        $p = ($v['VariableCustomPresentation'] ?? []) ?: ($v['VariablePresentation'] ?? []);
        $key = $p['PROFILE'] ?? ($p ? '' : (($v['VariableCustomProfile'] ?? '') ?: ($v['VariableProfile'] ?? '')));
        $profile = $key !== '' && IPS_VariableProfileExists($key) ? IPS_GetVariableProfile($key) : [];
        $profile['ProfileName'] = $key;
        $match = $this->classify($v, IPS_GetObject($Source), $profile, $this->searchNames());
        if (!$match) {
            return [];
        }
        [$draft] = $this->recommend($match);
        return $draft;
    }

    private function criteria(int $source, string $group, string $mode, string $op, string $state): array
    {
        $numeric = $source && IPS_VariableExists($source) && in_array(IPS_GetVariable($source)['VariableType'], [1,2], true);
        $battery = $group === 'Batterien' && $numeric;
        $manual = $group !== 'Intervallmeldungen' && (!$battery || $mode === 'Manuell' || $mode === '');
        $levels = $battery && $mode === 'Batteriestufen';
        $finished = $group === 'Fertigmelder';
        $caption = match ($group) {
            'Tür-/Fensterkontakte' => 'Kontakt melden bei',
            'Warnmeldungen' => 'Warnen bei',
            'Batterien' => 'Batteriewarnung bei',
            'Fertigmelder' => 'Fertig bei',
            default => 'Melden bei'
        };
        return [
            'CustomGroup'=>['visible'=>$group === 'Eigene Gruppe'],
            'SensorKind'=>['visible'=>$group === 'Warnmeldungen'],
            'BatteryMode'=>['visible'=>$battery],
            'CellType'=>['visible'=>$battery && $mode === 'Volt'],
            'StageEmpty'=>['visible'=>$levels],
            'Op'=>['visible'=>$manual, 'caption'=>$caption],
            'State'=>['visible'=>$manual && in_array($op, ['=','!='], true) && count($this->stateChoices($source, $state)) > 1],
            'Limit'=>['visible'=>$levels || ($manual && $this->needsLimit($op) && ($state === '' || !in_array($op, ['=','!='], true))),
                'caption'=>$levels ? 'Warnen bis Stufe' : ($finished || in_array($op, ['<','<=','>','>='], true) ? 'Grenzwert' : 'Wert')],
            'IntervalMinutes'=>['visible'=>$group === 'Intervallmeldungen' || $op === 'Intervall'],
            'FinishMinutes'=>['visible'=>$finished && in_array($op, ['<','<='], true)]
        ];
    }

    public function SourceChanged(int $Source, bool $Display = false, bool $Speech = false): void
    {
        $this->UpdateFormField('Finish', 'value', false);
        $options = $this->choices($Source, true);
        $op = $options[0]['value'];
        $this->UpdateFormField('Op', 'options', json_encode($options));
        $this->UpdateFormField('Op', 'value', $op);
        $this->UpdateFormField('Limit', 'value', '');
        $this->ConditionChanged($op);
        $draft = $this->sourceDefaults($Source);
        if (!$draft) {
            return;
        }
        foreach (['GroupName','AutoPush','Priority','Sound'] as $field) {
            $this->UpdateFormField($field, 'value', $draft[$field] ?? 'bell');
        }
        $this->splitState($draft);
        $this->UpdateFormField('State', 'options', json_encode($this->stateChoices($Source)));
        $this->UpdateFormField('State', 'value', $draft['State'] ?? '');
        $this->GroupChanged($draft['GroupName']);
        $this->PushChanged($draft['AutoPush'], $Display, $Speech);
        if (in_array($draft['Op'], array_column($options, 'value'), true)) {
            $this->UpdateFormField('Op', 'value', $draft['Op']);
            $this->ConditionChanged($draft['Op'], $draft['GroupName']);
            $this->UpdateFormField('Limit', 'value', $draft['Limit']);
        }
        if (($draft['BatteryMode'] ?? 'Manuell') !== 'Manuell' && ($draft['CellType'] ?? '') !== 'Unknown') {
            foreach (['CellType','StageEmpty','BatteryMode'] as $field) {
                if (isset($draft[$field])) {
                    $this->UpdateFormField($field, 'value', $draft[$field]);
                }
            }
            $this->UpdateFormField('Limit', 'visible', false);
            $editor = json_decode($this->RuleForm($Source, $draft['Op'], $draft['BatteryMode'], $draft['Limit']), true);
            $this->UpdateFormField('Op', 'options', json_encode(array_column($editor, null, 'name')['Op']['options']));
        }
    }

    public function ConditionChanged(string $Op, string $Group = ''): void
    {
        $this->UpdateFormField('FinishMinutes', 'visible', $Group === 'Fertigmelder' && in_array($Op, ['<','<='], true));
        $this->UpdateFormField('BatteryMode', 'value', 'Manuell');
        $this->UpdateFormField('Limit', 'visible', $this->needsLimit($Op));
    }

    public function TestChannel(string $Channel, string $Row): string
    {
        $rule = json_decode($Row, true, 512, JSON_THROW_ON_ERROR);
        if (!empty($rule['_checked']) && in_array($Channel, ['Speech','Mail','SMS','Pushover'], true)) {
            $speech = $Channel === 'Speech';
            $ids = $speech ? array_map(fn($i) => (string) ($rule['VoiceTarget'.$i] ?? ''), range(1, 10))
                : (json_decode($rule[$Channel.'Selection'] ?? '[]', true) ?: []);
            $selected = array_fill_keys(array_filter($ids, static fn($id) => $id !== ''), true);
            $ids = array_keys(array_filter(array_replace($selected, $rule['_checked'])));
            if ($speech) {
                if (count($ids) > 10) {
                    return 'Maximal zehn Lautsprecher pro Melder.';
                }
                for ($i = 1; $i <= 10; $i++) {
                    $rule['VoiceTarget'.$i] = (string) ($ids[$i-1] ?? '');
                }
            } else {
                $rule[$Channel.'Selection'] = json_encode($ids, JSON_THROW_ON_ERROR);
            }
        }
        unset($rule['_checked']);
        $rule['AutoPush'] = $Channel === 'Push';
        $rule['ToLaMetric'] = $Channel === 'Display';
        $rule['ToVoiceMonkey'] = $Channel === 'Speech';
        $rule['ToMail'] = $Channel === 'Mail';
        $rule['ToSMS'] = $Channel === 'SMS';
        $rule['ToPushover'] = $Channel === 'Pushover';
        $targets = $rule['AutoPush'] ? $this->enabledIDs('Visu') : [];
        if ($rule['AutoPush'] && !$targets) {
            return 'Bitte zuerst eine Ziel-Visu speichern.';
        }
        return $this->TestRule(json_encode($targets), json_encode($rule, JSON_THROW_ON_ERROR));
    }

    public function TestRule(string $Targets, string $Row): string
    {
        $defaults = $this->ruleDefaults();
        $rule = $this->withRecipientSelections(json_decode($Row, true, 512, JSON_THROW_ON_ERROR)) + $defaults;
        $this->restoreMessageTexts($rule, $defaults);
        if (!$rule['Source'] || !IPS_VariableExists((int) $rule['Source'])) {
            return 'Bitte einen Melder mit gültiger Variable und Nachricht auswählen.';
        }
        $rule['Test'] = true;
        $source = (int) $rule['Source'];
        $rule['Problem'] = $this->communicationError($source, $this->reachabilityMap([$source]));
        $this->migrateRow($rule);
        $rule['GroupName'] = $this->groupName($rule);
        $this->applyGroupMode($rule);
        $rule['Finish'] = $rule['GroupName'] === 'Fertigmelder' || $rule['Finish'];
        $this->normalizeStatus($rule);
        $value = GetValue((int) $rule['Source']);
        $results = [];
        $targets = array_unique(array_map('intval', json_decode($Targets, true, 512, JSON_THROW_ON_ERROR)));
        $targets = $this->destinations($rule, array_filter($targets, static fn($id) => $id > 0));
        foreach ($targets as [$target, $mailID, $recipientKey]) {
            $rule['SMSKey'] = $target === self::SMS ? $recipientKey : '';
            if ($target === self::PUSHOVER) {
                $rule['PushoverKey'] = $recipientKey;
            }
            $rule['MailID'] = $mailID;
            try {
                if ($target >= 0 && !in_array($this->channel($target), ['VISU', 'WFC'], true)) {
                    throw new RuntimeException('Keine gültige Visu');
                }
                $rule['Target'] = $target;
                $this->deliverOutput($rule, $this->renderOutput($rule, $rule['Body'], $value, false), false);
                $results[] = ($target < 0 ? $this->destinationName($target, $mailID, $recipientKey) : IPS_GetName($target)) . ' – angenommen';
            } catch (Throwable $e) {
                $results[] = $this->destinationName($target, $mailID, $recipientKey) . ' – ' . $e->getMessage();
            }
        }
        return $results ? implode(PHP_EOL, $results) : 'Bitte zuerst eine Ausgabe auswählen.';
    }

    private function bindLimitInputs(array &$field, string $refresh): void
    {
        $name = $field['name'] ?? '';
        if ($name === 'LowPercent' || (str_starts_with($name, 'Volt') && str_ends_with($name, 'Low'))) {
            $field['onChange'] = $refresh;
        }
        if (isset($field['items'])) {
            foreach ($field['items'] as &$child) {
                $this->bindLimitInputs($child, $refresh);
            }
        }
    }

    private function customPack(string $cell): bool
    {
        return round($this->ReadPropertyFloat('Volt' . $cell . 'Low'), 3) !== self::VOLTS[$cell][0]
            || round($this->ReadPropertyFloat('Volt' . $cell . 'Empty'), 3) !== self::VOLTS[$cell][1];
    }

    private function addCustomPacks(array &$fields, bool $columns = false): void
    {
        foreach ($fields as &$field) {
            if (($field['name'] ?? '') !== 'CellType') {
                continue;
            }
            $saved = json_decode($this->ReadPropertyString('Rules'), true) ?: [];
            $types = array_column($saved, 'CellType');
            foreach (self::OLD_PACKS + ['V1p55'=>null] as $cell => $pack) {
                if (in_array($cell, $types, true) && ($pack === null || $this->customPack($cell))) {
                    $label = $pack === null ? '1,55' : str_replace('.', ',', (string) (1.5 * self::ALKALINE[$pack]));
                    $option = ['value'=>$cell, 'caption'=>$label . ' V (bisherige Grenzen)'];
                    if ($columns) {
                        $field['edit']['options'][] = $option;
                    } else {
                        $field['options'][] = $option;
                    }
                }
            }
        }
    }

    private function voltageLimit(string $cell, string $suffix, array $inputs = []): float
    {
        $count = self::ALKALINE[$cell] ?? 1;
        $key = 'Volt' . ($count > 1 ? 'V1p5' : $cell) . $suffix;
        $value = is_numeric($inputs[$key] ?? null) ? (float) $inputs[$key] : $this->ReadPropertyFloat($key);
        return round($value * $count, 3);
    }

    private function limitPreview(array $row, array $inputs = []): string
    {
        $mode = $row['BatteryMode'] ?? 'Manuell';
        if (str_starts_with($mode, 'Volt')) {
            $cell = $row['CellType'] ?? '';
            if ($this->missingVoltageGroup($row)) {
                return '';
            }
            return str_replace('.', ',', (string) $this->voltageLimit($cell, 'Low', $inputs)) . ' V';
        }
        if (str_starts_with($mode, 'Prozent') || str_starts_with($mode, 'Matter')) {
            return ($inputs['LowPercent'] ?? $this->ReadPropertyInteger('LowPercent')) . ' %';
        }
        return (string) ($row['Limit'] ?? '');
    }

    public function RefreshLimits(string $Rows, string $Inputs): void
    {
        $inputs = json_decode($Inputs, true, 512, JSON_THROW_ON_ERROR);
        foreach (json_decode($Rows, true, 512, JSON_THROW_ON_ERROR) as $index => [$mode, $cell, $limit, $previous]) {
            $row = ['BatteryMode'=>$mode, 'CellType'=>$cell, 'Limit'=>$limit];
            $preview = $this->limitPreview($row, $inputs);
            if ($previous !== $preview) {
                $this->UpdateFormField('Rules', 'values.' . $index . '.LimitPreview', $preview);
            }
        }
    }

    private function missingVoltageGroup(array $r): bool
    {
        return str_starts_with($r['BatteryMode'] ?? '', 'Volt')
            && !isset(self::VOLTS[$r['CellType'] ?? '']) && !isset(self::ALKALINE[$r['CellType'] ?? '']);
    }

    private function thresholds(array $r): ?array
    {
        $mode = $r['BatteryMode'] ?? 'Manuell';
        if (str_starts_with($mode, 'Volt')) {
            if ($this->missingVoltageGroup($r)) {
                return null;
            }
            return [$this->voltageLimit($r['CellType'], 'Low'), $this->voltageLimit($r['CellType'], 'Empty')];
        }
        $scale = str_starts_with($mode, 'Matter') ? 2 : 1;
        return [$scale * $this->ReadPropertyInteger('LowPercent'), $scale * $this->ReadPropertyInteger('EmptyPercent')];
    }

    private function isLithiumDevice(string $path, int $source): bool
    {
        if ($source && IPS_VariableExists($source)) {
            $parent = IPS_GetObject($source)['ParentID'] ?? 0;
            if ($parent && IPS_InstanceExists($parent)) {
                $path .= ' ' . (IPS_GetInstance($parent)['ModuleInfo']['ModuleName'] ?? '');
            }
        }
        return preg_match('/ruuvi|shelly[\s_-]*blu[\s_-]*motion|(?<![a-z0-9])CR(?:2032|2450|2025|2016|1632|1220|2477|123A?|2)T?(?![a-z0-9])|(?<![\d.,])3\s*V\s*(?:Li\b|Lithium)|Lithium\s*3\s*V/iu', $path) === 1;
    }

    private function voltageGroup(string $path, float $value, int $source): array
    {
        $path = str_replace([',', '_'], ['.', ' '], $path);
        if ($this->isLithiumDevice($path, $source)) {
            return ['Lithium', '3 V Lithium'];
        }
        if (preg_match('/\b([1-8])\s*[x×]\s*(?:1\.5\s*v\b|aaa?\b|LR0?[36]\b)/iu', $path, $pack)) {
            return [array_search((int) $pack[1], self::ALKALINE, true), 'Zellen in Reihe'];
        }
        if (preg_match('/\bSR44\b|(?<![\d.])1\.55\s*V\b/i', $path)) {
            return ['Unknown', 'Batterietyp prüfen'];
        }
        if (preg_match('/Pontos[ _-]*Base|6LR61/i', $path)) {
            return ['V9', '9 V Block'];
        }
        if (preg_match('/\b(A23|23A)\b/i', $path)) {
            return ['V12', 'A23'];
        }
        if (preg_match('/(?<![\d.])(1\.5|3|4\.5|6|7\.5|9|10\.5|12)(?:\.0+)?\s*V\b/i', $path, $nominal)) {
            $key = 'V' . str_replace('.', 'p', $nominal[1]);
            $groups = self::OLD_PACKS + ['V7p5'=>'Alk5', 'V10p5'=>'Alk7'];
            return [$groups[$key] ?? $key, 'Nennspannung'];
        }
        if ($value < 0.6 || $value > 14) {
            return ['Unknown', 'Kein plausibler Messwert'];
        }
        $key = match (true) {
            $value <= 1.85 => 'V1p5',
            $value <= 3.55 => 'Alk2',
            $value <= 5.2 => 'Alk3',
            $value <= 7.0 => 'Alk4',
            $value <= 8.3 => 'Alk5',
            $value <= 10.1 => 'V9',
            $value <= 11.4 => 'Alk7',
            default => 'V12'
        };
        return [$key, 'Geschätzt'];
    }

    private function batteryDraft(array $v, array $obj, array $p, array $profile, string $kind): array
    {
        $id = $v['VariableID'];
        $rule = ['Source'=>$id, 'Enabled'=>false, 'Priority'=>'Warnung', 'Title'=>'Batterie',
            'Body'=>'{meldung}', 'Op'=>'<', 'Limit'=>'', 'BatteryMode'=>'Manuell'];
        $condition = 'Wert festlegen';
        $hint = 'Grenzwert prüfen';
        if ($kind === 'percent' || $kind === 'levels') {
            $matter = stripos($obj['ObjectIdent'] ?? '', 'BatPercentRemaining') !== false;
            $levels = $p['OPTIONS'] ?? ($profile['Associations'] ?? []);
            if (!empty($p['INTERVALS_ACTIVE']) && empty($p['PERCENTAGE'])) {
                $levels = $p['INTERVALS'] ?? [];
            }
            if (is_string($levels)) {
                $levels = json_decode($levels, true) ?: [];
            }
            $stages = [];
            foreach ($levels as $entry) {
                $value = $entry['Value'] ?? $entry['IntervalMinValue'] ?? null;
                $label = trim($entry['Name'] ?? $entry['Caption'] ?? $entry['ConstantValue'] ?? '');
                if (is_numeric($value) && $label !== '' && !preg_match('/unknown|unbekannt/iu', $label)) {
                    $stages[] = (int) $value;
                }
            }
            sort($stages);
            $percentUnit = str_contains($p['SUFFIX'] ?? $profile['Suffix'] ?? '', '%') || !empty($p['PERCENTAGE']);
            if (!$matter && !$percentUnit && $v['VariableType'] === 1 && count($stages) >= 3 && count($stages) <= 10) {
                $rule['BatteryMode'] = 'Batteriestufen';
                $rule['StageEmpty'] = (string) $stages[0];
                $rule['Op'] = '<=';
                $rule['Limit'] = (string) $stages[count($stages) >= 4 ? 1 : 0];
                $condition = '≤ ' . $rule['Limit'] . ', leer ' . $rule['StageEmpty'];
                $hint = 'Stufen statt Prozent';
            } elseif ($kind === 'percent') {
                $rule['BatteryMode'] = $matter ? 'Matter 0–200' : 'Prozent';
                [$low, $empty] = $this->thresholds($rule);
                $factor = $matter ? 2 : 1;
                $rule['Limit'] = (string) $low;
                $condition = '< ' . ($low / $factor) . ' %, leer ≤ ' . ($empty / $factor) . ' %';
                $hint = $rule['BatteryMode'];
            }
        } elseif ($kind === 'voltage') {
            $rule['BatteryMode'] = 'Volt';
            $value = (float) ($v['VariableValue'] ?? GetValue($id));
            [$group, $hint] = $this->voltageGroup(IPS_GetLocation($id), $value, $id);
            $rule['CellType'] = $group;
            $condition = 'Messwert prüfen';
            if ($group !== 'Unknown') {
                [$low, $empty] = $this->thresholds($rule);
                $rule['Limit'] = (string) $low;
                $condition = 'Warnung < ' . str_replace('.', ',', (string) $low) . ' V';
                $hint .= ' · ' . str_replace('.', ',', (string) $value) . ' V';
            }
        }
        return [$rule, ['ID'=>$id, 'Kind'=>'Batterie', 'Hint'=>$hint, 'Condition'=>$condition]];
    }

    private function ruleDefaults(): array
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        // A missing list can still mean a legacy single condition. An explicit [] always wins.
        return ['GateRows'=>''] + array_column($form['elements'][0]['columns'], 'add', 'name');
    }

    private const SEARCH_NAMES = [
        'WindowNames'=>'Fenster', 'DoorNames'=>'Tür', 'WaterNames'=>'Wassersensor',
        'ApplianceNames'=>'Haushaltsgerät'
    ];

    private function searchNames(): array
    {
        $names = [];
        foreach (self::SEARCH_NAMES as $key => $category) {
            foreach (explode(',', $this->ReadPropertyString($key)) as $term) {
                $term = trim($term);
                if ($term !== '') {
                    $names['/(?<![\p{L}\d])' . preg_quote($term, '/') . '(?![\p{L}\d])/iu'] = $category;
                }
            }
        }
        return $names;
    }

    private function finishDraft(array $v, string $path, string $name, string $unit, array $options): ?array
    {
        $presentation = ($v['VariableCustomPresentation'] ?? []) ?: ($v['VariablePresentation'] ?? []);
        $states = ($options || !empty($presentation['INTERVALS_ACTIVE'])) ? $this->labelsFor($v) : [];
        $hasRunCycle = preg_grep('/^(läuft|in betrieb|running|in progress|gestartet)$/iu', $states)
            && preg_grep('/^(programmende|fertig|beendet|abgeschlossen|finished|completed?|done)$/iu', $states);
        if (!$hasRunCycle && !preg_match('/haushaltsgerät|waschmaschine|waschtrockner|tumbler|trockner|geschirrsp[üu]ler|spülmaschine|backofen|3d[ -]?(drucker|printer)|ladegerät|ladestation|wallbox|washing machine|dishwasher|dryer|charger/iu', $path)) {
            return null;
        }
        $name = basename(str_replace('\\', '/', $name));
        $type = $v['VariableType'];
        $limit = '';
        $op = '';
        if (in_array($type, [1,2], true) && in_array(strtolower(trim($unit)), ['', 'w', 'kw', 'watt'], true)
            && preg_match('/^(wirkleistung|leistung|aktuelle leistung|leistungsaufnahme|ladeleistung|power|active[ _]?power|current power)(\s*[\[(]?k?w[\])]?)?$/iu', $name)) {
            $op = '<=';
            $limit = stripos($unit . $name, 'kw') !== false ? '0.005' : '5';
            $condition = '≤ 5 W · 2 min';
        } else {
            foreach ($states ?: $this->labelsFor($v) as $code => $label) {
                if (preg_match('/^(programmende|fertig|beendet|abgeschlossen|finished|complete[d]?|done)$/iu', trim($label))) {
                    $limit = (string) $code;
                    $op = $type === 0 ? ($code ? 'Ein' : 'Aus') : 'Status ' . $limit;
                    $condition = $label;
                    break;
                }
            }
            if (!$op && $type === 0 && preg_match('/^(fertig|programmende|finished|done|läuft|in betrieb|running)$/iu', $name)) {
                $op = preg_match('/läuft|betrieb|running/iu', $name) ? 'Aus' : 'Ein';
                $condition = $name . ' → ' . $op;
            }
        }
        if (!$op) {
            return null;
        }
        return [['Source'=>$v['VariableID'], 'GroupName'=>'Fertigmelder', 'AutoPush'=>true, 'Priority'=>'Info',
            'Sound'=>'bell', 'Op'=>$op, 'Limit'=>$limit, 'FinishMinutes'=>2, 'Body'=>'{meldung}'],
            ['Kind'=>'Fertigmelder', 'Condition'=>$condition, 'Hint'=>'Programmende prüfen']];
    }

    private function lowBatteryFlag(array $v, array $obj): bool
    {
        return $v['VariableType'] === 0
            && preg_match('/^(?:low[_-]?bat(?:tery)?|battery[_-]?low)$/i', $obj['ObjectIdent'] ?? '') === 1;
    }

    // Only compare measurements belonging to one device instance. A category,
    // a room or a shared name is not evidence that two batteries are the same.
    private function batteryChoices(int $parent, array &$cache): array
    {
        if (!$parent || !IPS_InstanceExists($parent)) {
            return [];
        }
        if (isset($cache[$parent])) {
            return $cache[$parent];
        }
        $candidates = [];
        foreach (IPS_GetChildrenIDs($parent) as $id) {
            if (!IPS_VariableExists($id)) {
                continue;
            }
            $obj = IPS_GetObject($id);
            $ident = $obj['ObjectIdent'] ?? '';
            $v = IPS_GetVariable($id);
            $p = ($v['VariableCustomPresentation'] ?? []) ?: ($v['VariablePresentation'] ?? []);
            $key = $p['PROFILE'] ?? ($p ? '' : (($v['VariableCustomProfile'] ?? '') ?: ($v['VariableProfile'] ?? '')));
            if (!preg_match('/bat|akku|operating_?voltage/i', $ident . ' ' . $obj['ObjectName'] . ' ' . $key . ' ' . ($p['ICON'] ?? ''))) {
                continue;
            }
            $v['VariableID'] = $id;
            $value = $v['VariableValue'] ?? GetValue($id);
            if (empty($v['VariableUpdated']) || $value === null || !empty($obj['ObjectIsDisabled'])) {
                continue;
            }
            if ($this->lowBatteryFlag($v, $obj)) {
                $candidates[1][$id] = true;
                continue;
            }
            if (!in_array($v['VariableType'], [1,2], true)) {
                continue;
            }
            $profile = $key !== '' && IPS_VariableProfileExists($key) ? IPS_GetVariableProfile($key) : [];
            $profile['ProfileName'] = $key;
            $match = $this->classify($v, $obj, $profile);
            $mode = $match[0]['BatteryMode'] ?? '';
            if ($mode === 'Volt') {
                $candidates[3][$id] = true;
            } elseif (($mode === 'Prozent' || str_starts_with($mode, 'Matter')) && $value >= 0
                && $value <= ($mode === 'Prozent' ? 100 : 200)) {
                $candidates[2][$id] = true;
            }
        }
        ksort($candidates);
        // Several sources of the same kind may be separate sensors on a gateway.
        foreach ($candidates as $entries) {
            if (count($entries) > 1) {
                return $cache[$parent] = [];
            }
        }
        return $cache[$parent] = $candidates;
    }


    private function classify(array $v, array $obj, array $profile, array $names = []): ?array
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
        $path = IPS_GetLocation($v['VariableID']);
        foreach ($names as $pattern => $category) {
            if (preg_match($pattern, $path)) {
                $path .= ' ' . $category;
            }
        }
        if ($this->lowBatteryFlag($v, $obj)) {
            $id = $v['VariableID'];
            return [['Source'=>$id, 'Enabled'=>false, 'Title'=>'Batterie', 'Priority'=>'Warnung',
                'Op'=>'Ein', 'Limit'=>'', 'BatteryMode'=>'Manuell', 'Body'=>'{meldung}'],
                ['ID'=>$id, 'Kind'=>'Batterie', 'Condition'=>'Batterie schwach', 'Hint'=>'LOW_BAT']];
        }
        $finish = $battery ? null : $this->finishDraft($v, $path, $name, $p['SUFFIX'] ?? $profile['Suffix'] ?? '', $options);
        if ($finish) {
            return $finish;
        }
        $profileName = $profile['ProfileName'] ?? '';
        $rawId = $obj['ObjectIdent'] ?? '';
        $battery = $battery || preg_match('/BatPercentRemaining|BatReplacementNeeded|Operating_?Voltage$/i', $rawId);
        if ($battery && preg_match('/(zyklen|strom|leistung|preis|kosten|entladung|kwh|reserve|ladeziel|speicher|inverter|photovoltaik|wallbox)/iu', $name . ' ' . $path)) {
            return null;
        }
        if ($battery && preg_match('/^(battery|bat|batt)_?(status|state)$/i', $rawId) && $profileName !== '' && !str_starts_with($profileName, '~') && empty($options) && empty($profile['Suffix'])) {
            return null;
        }
        if ($battery && in_array($type, [1, 2], true)) {
            $unit = trim($p['SUFFIX'] ?? $profile['Suffix'] ?? '');
            $volts = preg_match('/volt|spannung/i', $meta) || strtolower($unit) === 'v';
            if ($volts && (strtolower($unit) === 'mv' || ($v['VariableValue'] ?? 0) > 30 || preg_match('/akku|rechargeable|ni[- ]?mh|li[- ]?ion|lipo|lithium[- ]?ion|rcr123|\blto\b/iu', $meta . ' ' . $path))) {
                return null;
            }
            $percent = $unit === '%' || str_contains($name, '%') || preg_match('/^batterie(stand|zustand|status)?$/iu', trim($name)) || $profileName === '~Battery.100'
                || (!empty($p['PERCENTAGE']) && ($p['MAX'] ?? null) == 100 && ($p['MIN'] ?? 0) == 0)
                || preg_match('/BatPercentRemaining|battery_?(percent(age)?|level|charge(_?state)?|variable)$|^(bat|batt|battery)$/i', $rawId);
            $levels = is_array($options) && count($options) >= 3 || !empty($p['INTERVALS_ACTIVE']);
            if ($volts || $percent || $levels) {
                return $this->batteryDraft($v, $obj, $p, $profile, $volts ? 'voltage' : ($percent ? 'percent' : 'levels'));
            }
        }
        $action = ($v['VariableCustomAction'] ?? 0) ?: ($v['VariableAction'] ?? 0);
        $switchUI = strtoupper($p['PRESENTATION'] ?? '') === '{60AE6B26-B3E2-BDB1-A3A1-BE232940664B}';
        $named = preg_match('/schalter|switch|relais|relay|steckdose|onoff|taster|fensterkontakt|türkontakt|doorcontact|windowcontact|schaltzustand/iu', $meta);
        $contact = preg_match('/fenster|tür|tuere?|window|door|tor(kontakt|antrieb)|kontakt|contact/iu', $meta . ' ' . $path);
        $device = preg_match('/pumpe|pump|steckdose|socket|boiler|heizstab|lüfter|ventilator|ventil|waschmaschine|tumbler|geschirr|trockner/iu', $path);
        $light = preg_match('/licht|lampe|light|relais|relay/iu', $path);
        $setting = preg_match('/config|install.?test|ftp|e-?mail|tracking|kamera|aufzeichnung|status.?led|led.?status|mute|automatik|modus|enabled|option|testbool|duty.?cycle|unreach|sabotage/i', $name . ' ' . $rawId);
        if (!$battery && !$setting && preg_match('/wassersensor|wassermelder|leckage|water.?leak|waterlevel.?detected|moisture.?detected|feuchtigkeit erkannt|wasser erkannt|water.?detected|water.?sensor|flood|leak.?detect/iu', $path . ' ' . $meta)) {
            $moisture = preg_match('/moisture|feuchtigkeit/iu', $name . ' ' . $rawId);
            $general = preg_match('/^(alarmstate|alarm_state|status)$/i', $rawId);
            $signal = preg_match('/^(water_?level_?detected|water_?detected|leak_?detected|flood_?detected|water_?leak)$/i', $rawId);
            $trigger = null;
            foreach ($this->labelsFor($v) as $code => $label) {
                if (preg_match('/^(wasser( erkannt)?|feuchtigkeit erkannt|moisture detected|wasseraustritt|leckage|water detected|wet|leak|flood|nass)$/iu', $label)) {
                    $trigger = $code;
                    $signal = true;
                    break;
                }
                if (preg_match('/^(alarm|aktiv|erkannt|feucht)$/iu', $label)) {
                    $trigger = $code;
                }
            }
            if ($signal) {
                $general = false;
            }
            if ($signal || $moisture || $general || ($type === 0 && $action <= 1 && preg_match('/wasser|leak|flood/i', $name))) {
                $confident = ($signal || ($moisture && ($type === 0 || $trigger !== null))) && !$general && $action <= 1 && ($type === 0 || $trigger !== null);
                $alarmTitle = $moisture ? 'Feuchtigkeit erkannt' : 'Wasser erkannt';
                $op = $type === 0 ? (($trigger === 0) ? 'Aus' : 'Ein') : '=';
                $limit = $type === 0 ? '' : (string) $trigger;
                $rule = ['Source'=>$v['VariableID'], 'Enabled'=>false, 'Op'=>$op, 'Limit'=>$limit,
                    'GroupName'=>'Warnmeldungen', 'SensorKind'=>$general ? 'Messwert' : ($moisture ? 'Feuchtigkeit' : 'Wasser'),
                    'AutoPush'=>$confident, 'Priority'=>$confident ? 'Alarm' : 'Info',
                    'Sound'=>$confident ? 'alarm' : 'bell', 'Title'=>'Symcon',
                    'Body'=>'{name} – {wert}'];
                $condition = $trigger !== null ? ($this->labelsFor($v)[$trigger] ?? $op) : ($type === 0 ? $op : 'Wert festlegen');
                return [$rule,['ID'=>$v['VariableID'],'Kind'=>'Wasser','Hint'=>$confident ? $alarmTitle : 'Status prüfen','Condition'=>$condition]];
            }
        }
        $on = $low = null;
        $hasOpen = $hasClosed = $off = false;
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['Value'])) {
                continue;
            }
            $caption = trim($option['Caption'] ?? $option['Name'] ?? '');
            $hasOpen = $hasOpen || preg_match('/^(offen|open|opened|geöffnet)$/iu', $caption);
            $hasClosed = $hasClosed || preg_match('/^(geschlossen|closed|zu|shut)$/iu', $caption);
            if (preg_match('/^(an|ein|on|aktiv|eingeschaltet|offen|open|opened|geöffnet)$/iu', $caption)) {
                $on = $option['Value'];
            }
            if (preg_match('/^(aus|off|inaktiv|ausgeschaltet|geschlossen|closed)$/iu', $caption)) {
                $off = true;
            }
            if (preg_match('/schwach|leer|niedrig|kritisch|wechseln|\blow\b|empty/iu', $caption)) {
                $low = $option['Value'];
            }
        }
        if ($hasOpen && $hasClosed) {
            $contact = true;
            $off = true;
        }
        if (!$battery && $setting && !$switchUI && !$named && $action <= 1 && !$off) {
            return null;
        }
        if (!$battery && !($type === 0 && !$setting && ($contact || $device || $light) && preg_match('/state|status|zustand|kontakt|contact|fenster|window|door|tür|schalt|pumpe|relais|licht|steckdose/iu', $meta)) && !$switchUI && !$named && !($type === 0 && $action > 1) && !($off && $on !== null)) {
            return null;
        }
        $op = $type === 0 ? 'Ein' : '=';
        $limit = $type === 3 || $type === 0 ? '' : '1';
        $hint = 'Wert und Richtung prüfen';
        $mapped = $battery ? $low : $on;
        if ($battery && $type === 0 && ($profileName === '~Battery.Reversed' || preg_match('/battery_?ok$/i', $rawId))) {
            $op = 'Aus';
            $hint = 'Batterie OK invertiert';
        } elseif ($mapped !== null) {
            if ($type === 0) {
                $op = (bool) $mapped ? 'Ein' : 'Aus';
            } else {
                $limit = (string) $mapped;
            }
            $hint = 'Zustandsbezeichnung';
        } elseif ($battery && $type === 0 && preg_match('/low[_ -]?bat|bat(t|tery)?[_ -]?low|~Battery\b|schwach/i', $meta)) {
            $hint = 'Batteriewarnung';
        } elseif ($battery || $type !== 0) {
            $limit = '';
        } elseif ($switchUI) {
            $hint = 'Schalterdarstellung';
        } elseif ($action > 1) {
            $hint = 'Schaltbare Ja/Nein-Variable';
        }
        $kind = match (true) {
            (bool) $battery => 'Batterie',
            (bool) $setting => 'Einstellung',
            (bool) $contact => 'Kontakt',
            (bool) $device => 'Gerät',
            (bool) $light => 'Licht / Relais',
            default => 'Schalter'
        };
        $rule = ['Source' => $v['VariableID'], 'Enabled' => false, 'Op' => $op, 'Limit' => $limit,
            'Priority' => $battery ? 'Warnung' : 'Info', 'Title' => $kind,
            'Body' => '{meldung}'];

        $condition = ($type !== 0 && $limit === '') ? 'Wert festlegen' : trim($op . ' ' . $limit);
        return [$rule, ['ID' => $v['VariableID'], 'Kind' => $kind, 'Hint' => $hint, 'Condition' => $condition]];
    }

    private function recommend(array $match): array
    {
        [$rule, $item] = $match;
        $kind = $item['Kind'];
        $group = match ($kind) {
            'Batterie' => 'Batterien',
            'Kontakt' => 'Tür-/Fensterkontakte',
            default => 'Warnmeldungen'
        };
        $rule['GroupName'] ??= $group;
        $rule['Body'] = '{meldung}';
        $rule['AutoPush'] ??= $kind === 'Batterie' && !in_array($item['Condition'], ['Wert festlegen','Messwert prüfen'], true)
            && $item['Hint'] !== 'Wert und Richtung prüfen';
        if ($rule['AutoPush'] && !$this->hasPushTarget()) {
            $rule['AutoPush'] = false;
        }
        $item['Delivery'] = $rule['AutoPush'] ? 'Push · ' . $rule['Priority'] : 'Nur Liste';
        $item['GroupLabel'] = $rule['GroupName'];
        if (!in_array($kind, ['Batterie','Wasser','Fertigmelder'], true)) {
            $labels = $this->labelsFor(IPS_GetVariable($rule['Source']));
            $key = match ($rule['Op']) {
                'Ein'=>1, 'Aus'=>0, default=>$rule['Limit']
            };
            if (isset($labels[$key])) {
                $item['Condition'] = $labels[$key];
                if ($rule['Op'] === '=') {
                    $rule['Op'] = 'Status ' . $key;
                }
            }
        }
        return [$rule, $item];
    }

    private const CONTACT_GROUPS = ['Tür-/Fensterkontakte', 'Fenster', 'Türen'];
    private const GROUP_IMPORT = [-2=>'Tür-/Fensterkontakte', -4=>'Warnmeldungen'];

    // Negative sensor IDs are ignored, -1 clears exclusions, -2 to -4 import groups.
    public function Suggest(string $Rows, int $Selection, string $Picked = '[]', bool $Ignore = false): void
    {
        // Compatibility with dialogs opened before the search filters existed.
        $this->scan($Rows, $Selection, $Picked, $Ignore, true, null);
    }

    public function Search(string $Rows, int $Selection, string $Picked, bool $Ignore, bool $Extended, string $Shown): void
    {
        $this->scan($Rows, $Selection, $Picked, $Ignore, $Extended, json_decode($Shown, true, 512, JSON_THROW_ON_ERROR));
    }

    private function relevantSensor(array $rule, array $item, array $obj, array $v): bool
    {
        $ident = $obj['ObjectIdent'] ?? '';
        $name = $obj['ObjectName'];
        if (!empty($obj['ObjectIsDisabled']) || preg_match('/unreach|rssi|funkstärke|signalstärke|duty.?cycle|config.pending|sabotage|fehlercode|error.code|wartung|install.test/iu', $ident . ' ' . $name)) {
            return false;
        }
        if ($item['Kind'] === 'Fertigmelder') {
            return true;
        }
        if ($item['Kind'] === 'Batterie') {
            return $rule['AutoPush'] && !preg_match('/bms|temperatur|laufzeit|zyklen|strom|voltage.status|spannung.status/iu', $ident . ' ' . $name);
        }
        if ($item['Kind'] === 'Wasser') {
            return $rule['AutoPush'] && $rule['GroupName'] === 'Warnmeldungen';
        }
        if ($item['Kind'] !== 'Kontakt' || $rule['GroupName'] !== 'Tür-/Fensterkontakte'
            || (($v['VariableCustomAction'] ?? 0) ?: ($v['VariableAction'] ?? 0)) > 1) {
            return false;
        }
        return preg_match('/^(offen|geöffnet|open|opened)$/iu', trim($item['Condition'])) === 1
            || ($v['VariableType'] === 0 && !$this->labelsFor($v)
                && (preg_match('/^(state|contact|kontakt|öffnungszustand|open|window_open|door_open)$/iu', $ident)
                    || preg_match('/^(kontakt|contact|status|state|zustand|offen|open|fensterkontakt|türkontakt|fenster|tür|window|door)(?:[ _-].*)?$/iu', $name)));
    }

    private function scan(string $Rows, int $Selection, string $Picked, bool $Ignore, bool $extended, ?array $shown): void
    {
        if ($Selection === -3) {
            $Selection = -2;
        }
        $more = $Selection === -5;
        if ($more) {
            $Selection = 0;
        }
        $limit = $shown === null ? PHP_INT_MAX : (20 + ($more ? count($shown) : 0));
        $rules = json_decode($Rows, true, 512, JSON_THROW_ON_ERROR);
        $hidden = json_decode($this->ReadAttributeString('Ignored'), true) ?: [];
        $picked = array_fill_keys(array_filter(array_map('intval', json_decode($Picked, true, 512, JSON_THROW_ON_ERROR)),
            static fn($id) => $id > 0), true);
        if ($Ignore && $picked) {
            $hidden += $picked;
            $this->WriteAttributeString('Ignored', json_encode($hidden));
            $picked = [];
        }
        $bulk = self::GROUP_IMPORT[$Selection] ?? null;
        $counts = array_fill_keys(self::GROUP_IMPORT, 0);
        $defaults = $this->ruleDefaults();
        if ($Selection < 0 && $bulk === null) {
            if ($Selection === -1) {
                $hidden = [];
            } else {
                $hidden[-$Selection] = true;
            }
            $this->WriteAttributeString('Ignored', json_encode($hidden));
        }
        $saved = json_decode($this->ReadPropertyString('Rules'), true) ?: [];
        $configured = [];
        foreach (array_merge($saved, $rules) as $row) {
            $id = (int) ($row['Source'] ?? 0);
            if ($id > 0) {
                $configured[$id] = true;
            }
        }
        $skip = $configured + $hidden;
        if (!$rules && $saved && ($Selection > 0 || $picked || $bulk !== null)) {
            $this->UpdateFormField('DetectionStatus', 'caption', 'Melderliste leer, aber gespeicherte Melder vorhanden. Bitte Änderungen zuerst speichern oder die Instanz neu öffnen.');
            return;
        }
        $names = $this->searchNames();
        $profiles = $items = $batteryCache = $finishRanks = $eligibleGroups = [];
        $filtered = 0;
        if (!$extended) {
            foreach (array_merge($saved, $rules) as $configuredRule) {
                $source = (int) ($configuredRule['Source'] ?? 0);
                if (($configuredRule['GroupName'] ?? '') === 'Fertigmelder' && $source && IPS_VariableExists($source)) {
                    $finishRanks[IPS_GetObject($source)['ParentID'] ?? 0] = 0;
                }
            }
        }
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
                $obj = IPS_GetObject($id);
                $match = $this->classify($v, $obj, $profiles[$key], $names);
                if (!$match) {
                    continue;
                }
                if ($match[1]['Kind'] === 'Batterie') {
                    $sources = $this->batteryChoices($obj['ParentID'] ?? 0, $batteryCache);
                    $mode = $match[0]['BatteryMode'] ?? '';
                    if ($sources && ($mode !== 'Manuell' || $this->lowBatteryFlag($v, $obj))) {
                        $all = array_replace(...array_values($sources));
                        if (array_intersect_key($all, $configured) || !isset(reset($sources)[$id])) {
                            continue;
                        }
                    }
                }
                [$rule, $item] = $this->recommend($match);
                $group = $rule['GroupName'];
                if (!$extended && !$this->relevantSensor($rule, $item, $obj, $v)) {
                    $filtered++;
                    continue;
                }
                $parent = $obj['ParentID'] ?? 0;
                if (!$extended && $item['Kind'] === 'Fertigmelder' && $parent && IPS_InstanceExists($parent)) {
                    $score = match ($rule['Op']) {
                        '<=' => 3, 'Aus' => 2, default => 1
                    };
                    $item['_device'] = $parent;
                    $item['_score'] = $score;
                    $finishRanks[$parent] = min($finishRanks[$parent] ?? 4, isset($picked[$id]) || $Selection === $id ? 0 : $score);
                }
                $eligible = ($group === 'Warnmeldungen' && $item['Kind'] === 'Wasser' && $rule['AutoPush'])
                    || (in_array($group, self::CONTACT_GROUPS, true) &&
                        preg_match('/^(offen|geöffnet|open|opened)$/iu', trim($item['Condition'])) &&
                        (($v['VariableCustomAction'] ?? 0) ?: ($v['VariableAction'] ?? 0)) <= 1);
                if ($Selection === $id || isset($picked[$id]) || ($eligible && $bulk === $group && ($shown === null || isset($shown[$id])))) {
                    $rule['Enabled'] = true;
                    $rules[] = $rule + $defaults;
                    $added = true;
                } else {
                    if ($eligible) {
                        $eligibleGroups[$id] = $group;
                    }
                    $item['Picked'] = $more && !empty($shown[$id]);
                    $item['ID'] = (string) $id;
                    $items[] = $item + ['Path' => IPS_GetLocation($id)];
                }
            } catch (Throwable $e) {
                $this->SendDebug('Analyse', 'Variable ' . $id . ' – ' . $e->getMessage(), 0);
            }
        }
        foreach ($items as $index => $candidate) {
            if (isset($candidate['_device']) && $candidate['_score'] > $finishRanks[$candidate['_device']]) {
                unset($items[$index]);
                $filtered++;
            } else {
                unset($items[$index]['_device'], $items[$index]['_score']);
            }
        }
        $rank = array_flip(['Kontakt', 'Wasser', 'Fertigmelder', 'Batterie', 'Gerät', 'Licht / Relais', 'Schalter', 'Einstellung']);
        usort($items, static fn($a, $b) => [!$a['Picked'], $rank[$a['Kind']], $a['Path'], $a['ID']]
            <=> [!$b['Picked'], $rank[$b['Kind']], $b['Path'], $b['ID']]);
        $total = count($items);
        if (!$extended && $total > 20) {
            // Interleave the groups so a long list of contacts cannot hide other sensors.
            $rounds = $positions = $checked = [];
            foreach ($items as $item) {
                if ($item['Picked']) {
                    $checked[] = $item;
                    continue;
                }
                $group = $item['GroupLabel'];
                $position = $positions[$group] ?? 0;
                $rounds[$position][] = $item;
                $positions[$group] = $position + 1;
            }
            $items = array_merge($checked, ...$rounds);
        }
        $items = array_slice($items, 0, $limit);
        foreach ($items as $item) {
            if (isset($eligibleGroups[$item['ID']])) {
                $counts[$eligibleGroups[$item['ID']]]++;
            }
        }
        foreach (self::GROUP_IMPORT as $code => $name) {
            $caption = $code === -4 ? 'Wasser- und Feuchtigkeitsmelder' : $name;
            $this->UpdateFormField('Import' . abs($code), 'caption', $caption . ' übernehmen (' . $counts[$name] . ')');
            $this->UpdateFormField('Import' . abs($code), 'visible', $counts[$name] > 0);
        }
        $this->UpdateFormField('MoreSuggestions', 'visible', $total > count($items));
        $this->UpdateFormField('DetectionStatus', 'caption', count($items) . ' von ' . $total . ' Vorschlägen'
            . ($filtered ? ' · ' . $filtered . ' weitere in der erweiterten Suche' : ''));
        if ($added) {
            foreach ($rules as &$draft) {
                $this->restoreMessageTexts($draft, $defaults);
                $this->migrateRow($draft);
                $this->splitState($draft);
                $draft['GateRows'] = $this->gateFormRows($draft);
                $draft['LimitPreview'] = $this->limitPreview($draft);
                $draft['GroupPreview'] = $this->groupName($draft);
                $draft['ChannelPreview'] = $this->channelPreview($draft + $defaults);
                $draft['MessagePreview'] = $this->listMessage($draft + $defaults);
            }
            unset($draft);
            $this->UpdateFormField('Rules', 'values', json_encode($rules, JSON_THROW_ON_ERROR));
        }
        $this->UpdateFormField('Suggestions', 'values', json_encode($items, JSON_THROW_ON_ERROR));
    }

    private function applyGroupMode(array &$row): void
    {
        if ($row['GroupName'] === 'Intervallmeldungen') {
            $row['Op'] = 'Intervall';
            $row['BatteryMode'] = 'Manuell';
            $row['Finish'] = false;
            $row['SensorKind'] = 'Messwert';
            $row['Limit'] = '';
        }
    }

    private const OLD_SENSOR_GROUPS = ['Sensoren', 'Sensorstatus', 'Wassersensoren', 'Feuchtigkeit'];

    private function migrateRow(array &$row): bool
    {
        $legacyCells = ['Pair'=>'Alk2', 'Coin'=>'Lithium', 'AAli'=>'V1p5'];
        $cell = $row['CellType'] ?? '';
        // The previous form used one key for both a block and individual cells.
        // New explicit series selections have distinct keys and are never remapped.
        if ($cell === 'Alk6' || $cell === 'Alk8') {
            $id = (int) ($row['Source'] ?? 0);
            $path = $id && IPS_VariableExists($id) ? IPS_GetLocation($id) : '';
            $series = $cell === 'Alk6' ? 'Series6' : 'Series8';
            [$group] = $this->voltageGroup($path, 0.0, $id);
            $block = $cell === 'Alk6' ? 'V9' : 'V12';
            $legacyCells[$cell] = $group === $block ? $block : $series;
        }
        if (isset(self::OLD_PACKS[$cell]) && !$this->customPack($cell)) {
            $id = (int) ($row['Source'] ?? 0);
            $legacyCells[$cell] = $cell === 'V3' && $id && IPS_VariableExists($id)
                && $this->isLithiumDevice(IPS_GetLocation($id), $id) ? 'Lithium' : self::OLD_PACKS[$cell];
        }
        $changed = isset($legacyCells[$cell]);
        if ($changed) {
            $row['CellType'] = $legacyCells[$cell];
        }
        $group = $row['GroupName'] ?? '';
        if (!in_array($group, self::OLD_SENSOR_GROUPS, true)) {
            return $changed;
        }
        // Older water detectors encoded the type in the group or title.
        if ($group !== 'Sensoren' && !in_array($row['SensorKind'] ?? '', ['Wasser','Feuchtigkeit'], true)) {
            if ($group === 'Feuchtigkeit' || ($row['Title'] ?? '') === 'Feuchtigkeit erkannt') {
                $row['SensorKind'] = 'Feuchtigkeit';
            } elseif ($group === 'Wassersensoren' || ($row['Title'] ?? '') === 'Wasser erkannt') {
                $row['SensorKind'] = 'Wasser';
            }
        }
        $row['GroupName'] = 'Warnmeldungen';
        return true;
    }

    private function groupName(array $row): string
    {
        $name = trim((string) (($row['GroupName'] ?? '') === 'Eigene Gruppe' ? ($row['CustomGroup'] ?? '') : ($row['GroupName'] ?? '')));
        if (preg_match('/^Warnmeldung(en)?$/iu', $name)) {
            return 'Warnmeldungen';
        }
        return $name === 'Kontakte' ? 'Tür-/Fensterkontakte' : $name;
    }

    private const PUSH_FIELDS = ['Sound', 'Title', 'Body', 'Clear'];

    public function PushChanged(bool $Push, bool $Display = false, bool $Speech = false): void
    {
        foreach (['Push'=>$Push, 'Display'=>$Display, 'Speech'=>$Speech] as $channel => $visible) {
            foreach (['Test','Preview','Placeholders'] as $prefix) {
                $this->UpdateFormField($prefix.$channel, 'visible', $visible);
            }
            if (!$visible) {
                $this->UpdateFormField('ClearPreview'.$channel, 'visible', false);
            }
        }
        foreach (self::PUSH_FIELDS as $field) {
            $this->UpdateFormField($field, 'visible', $Push);
        }
        foreach (['PreviewDisplayRow','DisplayIcon','DisplayCycles','DisplaySound','DisplayText','DisplayClear'] as $field) {
            $this->UpdateFormField($field, 'visible', $Display);
        }
        foreach (['SpeakerChoices','SpeechText','SpeechClear'] as $field) {
            $this->UpdateFormField($field, 'visible', $Speech);
        }
    }

    public function GroupChanged(string $Group, string $Op = ''): void
    {
        // Clear the legacy flag when a user explicitly chooses a group.
        $this->UpdateFormField('Finish', 'value', false);
        $this->UpdateFormField('FinishMinutes', 'visible', $Group === 'Fertigmelder' && in_array($Op, ['<','<='], true));
        if ($Group === 'Fertigmelder') {
            $this->UpdateFormField('BatteryMode', 'value', 'Manuell');
            $this->UpdateFormField('Limit', 'visible', $this->needsLimit($Op));
        }
        $this->UpdateFormField('CustomGroup', 'visible', $Group === 'Eigene Gruppe');
    }

    private function rules(): Generator
    {
        $defaults = $this->ruleDefaults();
        $targets = $this->enabledIDs('Visu') ?: [0];
        foreach (json_decode($this->ReadPropertyString('Rules'), true) ?? [] as $i => $row) {
            $row['Enabled'] ??= false;
            $row['Op'] ??= 'Ein';
            $row = array_intersect_key($this->withRecipientSelections($row), $defaults) + $defaults;
            $this->restoreMessageTexts($row, $defaults);
            // Derive this legacy key to preserve the history of existing rules.
            $row['UseGate'] = (bool) $this->conditions($row);
            $this->migrateRow($row);
            $row['GroupName'] = $this->groupName($row);
            $this->applyGroupMode($row);
            $row['Finish'] = $row['GroupName'] === 'Fertigmelder' || $row['Finish'];
            unset($row['CustomGroup']);
            $this->normalizeStatus($row);
            if ($row['Enabled']) {
                // Track delivery independently for each selected destination.
                $destinations = $this->destinations($row, $targets);
                unset($row['ToLaMetric'], $row['ToVoiceMonkey']);
                $row['AutoPush'] = (bool) $destinations;
                foreach ($destinations ?: [[0, 0, '']] as [$id, $mailID, $recipientKey]) {
                    $row['SMSKey'] = $id === self::SMS ? $recipientKey : '';
                    if ($id === self::PUSHOVER) {
                        $row['PushoverKey'] = $recipientKey;
                    }
                    $row['MailID'] = $mailID;
                    $row['Target'] = $id;
                    yield $i => $row;
                }
            }
        }
    }

    private const DISPLAY = -1;
    private const SPEECH = -2;
    private const MAIL = -3;
    private const SMS = -4;
    private const PUSHOVER = -5;

    private function destinations(array $rule, array $visus): array
    {
        $ids = $rule['AutoPush'] ? $visus : [];
        if ($rule['ToLaMetric']) {
            $ids[] = self::DISPLAY;
        }
        if ($rule['ToVoiceMonkey']) {
            $ids[] = self::SPEECH;
        }
        $destinations = array_map(static fn($id) => [(int) $id, 0, ''], $ids);
        if (!empty($rule['ToMail'])) {
            $chosen = json_decode($rule['MailSelection'] ?? '[]', true);
            $mailIDs = array_intersect($this->enabledIDs('Mail'), is_array($chosen) ? $chosen : []);
            // Keep a missing target visible to rule validation and manual tests.
            foreach ($mailIDs ?: [0] as $id) {
                $destinations[] = [self::MAIL, $id, ''];
            }
        }
        if (!empty($rule['ToSMS'])) {
            $chosen = json_decode($rule['SMSSelection'] ?? '[]', true);
            $keys = is_array($chosen) ? array_unique(array_filter($chosen, 'is_string')) : [];
            foreach ($keys ?: [''] as $key) {
                $destinations[] = [self::SMS, 0, $key];
            }
        }
        if (!empty($rule['ToPushover'])) {
            $selected = json_decode($rule['PushoverSelection'] ?? '[]', true);
            $keys = is_array($selected) ? array_unique(array_filter($selected, 'is_string')) : [];
            foreach ($keys ?: [''] as $key) {
                $destinations[] = [self::PUSHOVER, 0, $key];
            }
        }
        return $destinations;
    }

    private function destinationName(int $id, int $mailID = 0, string $recipientKey = ''): string
    {
        return match ($id) {
            self::DISPLAY => 'LaMetric',
            self::SPEECH => 'Voice Monkey',
            self::SMS => 'SMS · ' . ($this->smsRecipients()[$recipientKey]['caption'] ?? 'Empfänger prüfen'),
            self::PUSHOVER => 'Pushover · ' . ($this->pushoverRecipients()[$recipientKey]['caption'] ?? 'Auswahl prüfen'),
            self::MAIL => 'E-Mail' . ($mailID ? ' · SMTP #' . $mailID : ''),
            default => 'Visu ' . $id
        };
    }

    private function speechTargets(array $rule, array $draft): array
    {
        if (!$rule) {
            $id = trim((string) ($draft['device'] ?? ''));
            if ($id === '' || str_contains($id, ',')) {
                throw new RuntimeException('Bitte einen Lautsprecher für die Testansage markieren.');
            }
            return [$id];
        }
        if (($rule['VoiceTarget1'] ?? '') === '') {
            throw new RuntimeException('Bitte in diesem Melder mindestens einen Lautsprecher auswählen.');
        }
        $known = $this->speakerOptions();
        $ids = [];
        for ($i = 1; $i <= 10; $i++) {
            $id = (string) ($rule['VoiceTarget'.$i] ?? '');
            if ($id === '') {
                continue;
            }
            if (!isset($known[$id])) {
                throw new RuntimeException('Lautsprecher nicht verfügbar. Bitte Auswahl im Melder prüfen.');
            }
            $ids[] = $id;
        }
        return array_values(array_unique($ids));
    }

    // Local 8x8 PNGs, independent of the online gallery.
    private const DISPLAY_ICONS = [
        'info'=>['Info', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAKUlEQVR4nGNgAAPx6v9wxAAHED4EIOSQ1aLog7OQdZAngdUadIchiwIAZOxc1c9GKCgAAAAASUVORK5CYII='],
        'battery'=>['Batterie', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAH0lEQVR4nGNgwAX+YwNQCaxKwZSKAIkSuI3CajkuAABE71AZwlv3HAAAAABJRU5ErkJggg=='],
        'window'=>['Fenster', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAGUlEQVR4nGMwfvUfK2IAYTCA8mHsAZfAigDYSFRhCqdByAAAAABJRU5ErkJggg=='],
        'door'=>['Tür', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAIUlEQVR4nGNgYGD4P1EEGTHAATKHWhL///+nxCg0t8IRAJpWLALXTAhsAAAAAElFTkSuQmCC'],
        'water'=>['Wasser', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAK0lEQVR4nGNggAHx6v8MWIF49X8schBRfBIocuLV/41f/ccih1MCTY6AqwBbNy1+y+j62QAAAABJRU5ErkJggg=='],
        'sensor'=>['Messwert', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAG0lEQVR4nGNgIBII/C/GLoRM4pbAFCJbAisAAHoQHKcmW6CVAAAAAElFTkSuQmCC'],
        'warning'=>['Warnung', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAMUlEQVR4nGNggIH/KgL/VQQY0ABEFIscSAgCkCWgamESCDnsEsimo9iE4CDpQJVARQCaeUV7XpLtQgAAAABJRU5ErkJggg=='],
        'done'=>['Fertig', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAI0lEQVR4nGNgIAkI/C/GLopFAiGKLImiFs7BYgJECKeFaCIAoykYIUqqjS0AAAAASUVORK5CYII='],
        'washer'=>['Waschmaschine', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAANUlEQVR4nGNgYGD4jwEYIADEVBEQ+F+MTQKnjv//xatBCF1CvPq/8SsQgsihS8A1EWEUpuUAZep8vRf0hEUAAAAASUVORK5CYII='],
        'clock'=>['Uhr', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAKklEQVR4nGNgAAPjV//hiAEOUDhwLlz0////KHJESUAAugQ+a7C4BdO5AGPlOSI/Za7mAAAAAElFTkSuQmCC'],
        'solar'=>['Sonne', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAK0lEQVR4nGNggIH/bxjQAZoQuor/E0X+TxRBl4eIosthSqCYhk05fsvRhADDpyMJG0mCMAAAAABJRU5ErkJggg=='],
        'energy'=>['Energie', 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAHUlEQVR4nGNgQAL/34AQOiBdFBlhl6bEDogEGgAADNUmXdJPTN8AAAAASUVORK5CYII=']
    ];

    private function suggestedIcon(array $row): string
    {
        $this->migrateRow($row);
        $group = $this->groupName($row);
        $source = (int) ($row['Source'] ?? 0);
        $label = trim($row['DeviceLabel'] ?? '');
        if ($source && IPS_VariableExists($source)) {
            $label .= ' ' . IPS_GetLocation($source);
        }
        if (in_array($group, self::CONTACT_GROUPS, true)) {
            return $group === 'Türen' || preg_match('/tür|tuer|door/iu', $label) ? 'door' : 'window';
        }
        if ($group === 'Batterien') {
            return 'battery';
        }
        if ($group === 'Fertigmelder' || !empty($row['Finish'])) {
            return preg_match('/waschmaschine|washing machine|washer/iu', $label) ? 'washer' : 'done';
        }
        if ($group === 'Warnmeldungen' && in_array($row['SensorKind'] ?? '', ['Wasser','Feuchtigkeit'], true)) {
            return 'water';
        }
        if ($group === 'Intervallmeldungen' || ($row['Op'] ?? '') === 'Intervall') {
            if (preg_match('/solar|photovoltaik|\bpv\b|pv[-_ ]?leistung/iu', $label)) {
                return 'solar';
            }
            return preg_match('/leistung|energie|strom|power/iu', $label) ? 'energy' : 'clock';
        }
        return $group === 'Warnmeldungen' ? 'warning' : 'info';
    }

    private function iconOptions(array $row): array
    {
        $options = [['value'=>'auto','caption'=>'Automatisch · ' . self::DISPLAY_ICONS[$this->suggestedIcon($row)][0]],
            ['value'=>'none','caption'=>'Ohne Icon']];
        foreach (self::DISPLAY_ICONS as $key => [$label]) {
            $options[] = ['value'=>$key,'caption'=>$label];
        }
        $options[] = ['value'=>'custom','caption'=>'Eigene LaMetric-ID'];
        return $options;
    }

    private function displayIcon(array $row): string
    {
        $key = $row['DisplayIcon'] ?? 'auto';
        if ($key === 'custom') {
            $id = strtolower(trim($row['DisplayIconID'] ?? ''));
            if (!preg_match('/^[ia]?[1-9][0-9]*$/D', $id)) {
                throw new RuntimeException('LaMetric-Icon-ID prüfen. Eine Zahl, i123 oder a123 eingeben.');
            }
            return is_numeric($id) ? 'i' . $id : $id;
        }
        if ($key === 'auto') {
            $key = $this->suggestedIcon($row);
        }
        return isset(self::DISPLAY_ICONS[$key]) ? 'data:image/png;base64,' . self::DISPLAY_ICONS[$key][1] : '';
    }

    private function displayPreview(array $row, string $caption): array
    {
        if (empty($row['ToLaMetric'])) {
            return ['', $caption];
        }
        try {
            $icon = $this->displayIcon($row);
        } catch (RuntimeException $e) {
            return ['', $caption . PHP_EOL . $e->getMessage()];
        }
        if ($icon === '' || str_starts_with($icon, 'data:')) {
            return [$icon, $caption];
        }
        // Only the public icon ID goes to the gallery. Never send device credentials or text.
        $cache = json_decode($this->GetBuffer('GalleryPreview'), true);
        if (($cache['id'] ?? '') !== $icon || ($cache['until'] ?? 0) <= time()) {
            $extension = $icon[0] === 'a' ? 'gif' : 'png';
            $url = 'https://developer.lametric.com/content/apps/icon_thumbs/' . substr($icon, 1) . '.' . $extension;
            $image = '';
            try {
                $bytes = $this->readGalleryImage($url);
                $size = @getimagesizefromstring($bytes);
                if ($size && $size[0] === 8 && $size[1] === 8 && $size['mime'] === 'image/' . $extension) {
                    $image = 'data:' . $size['mime'] . ';base64,' . base64_encode($bytes);
                }
            } catch (Throwable $e) {
                // Offline previews must not interrupt editing or change the actual notification.
            }
            $cache = ['id'=>$icon, 'image'=>$image, 'until'=>time() + ($image === '' ? 30 : 3600)];
            $this->SetBuffer('GalleryPreview', json_encode($cache));
        }
        return [$cache['image'], $caption . ($cache['image'] === '' ? PHP_EOL . 'Icon ' . $icon . ' · Vorschau nicht verfügbar' : '')];
    }

    protected function readGalleryImage(string $url): string
    {
        $context = stream_context_create(['http'=>['timeout'=>2, 'follow_location'=>0]]);
        $data = @file_get_contents($url, false, $context, 0, 65537);
        return $data !== false && strlen($data) <= 65536 ? $data : '';
    }

    private static function displaySounds(): array
    {
        $sounds = [''=>'Ohne Ton', 'notification'=>'Benachrichtigung 1',
            'notification2'=>'Benachrichtigung 2', 'notification3'=>'Benachrichtigung 3',
            'notification4'=>'Benachrichtigung 4', 'open_door'=>'Tür öffnen',
            'knock-knock'=>'Klopfen', 'water1'=>'Wasser 1', 'water2'=>'Wasser 2',
            'energy'=>'Energie', 'letter_email'=>'E-Mail', 'bicycle'=>'Fahrrad', 'car'=>'Auto',
            'cash'=>'Kasse', 'cat'=>'Katze', 'dog'=>'Hund 1', 'dog2'=>'Hund 2',
            'statistic'=>'Statistik', 'thunder'=>'Donner', 'wind'=>'Wind', 'wind_short'=>'Wind kurz',
            'win'=>'Gewinn 1', 'win2'=>'Gewinn 2', 'lose1'=>'Verlust 1', 'lose2'=>'Verlust 2'];
        foreach (['positive'=>['Positiv', 6], 'negative'=>['Negativ', 5], 'alarm'=>['Alarm', 13]] as $prefix => [$label, $count]) {
            for ($i = 1; $i <= $count; $i++) {
                $sounds[$prefix . $i] = $label . ' ' . $i;
            }
        }
        return $sounds;
    }

    private function externalRequest(int $id, string $message, bool $check = false, array $draft = [], array $rule = []): array
    {
        $voice = $id === self::SPEECH;
        if ($draft && !isset($draft['url'], $draft['key'])) {
            throw new RuntimeException('Unvollständige Formulareingaben. Bitte Formular neu öffnen.');
        }
        $url = trim($draft['url'] ?? $this->ReadPropertyString($voice ? 'VoiceURL' : 'LaMetricURL'));
        if (!$voice && filter_var($url, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $url = 'http://' . $url . ':8080';
        }
        $parts = parse_url($url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || empty($parts['host']) ||
            !in_array($parts['scheme'], $voice ? ['https'] : ['http','https'], true) ||
            array_intersect(['user','pass','fragment','query'], array_keys($parts)) || str_contains($url, '\\')) {
            throw new RuntimeException($voice ? 'Voice Monkey benötigt eine gültige HTTPS-URL.' : 'Bitte die IP-Adresse der LaMetric TIME prüfen.');
        }
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($voice) {
            $token = trim($draft['key'] ?? $this->ReadPropertyString('VoiceToken'));
            if ($token === '' || preg_match('/[\r\n]/', $token)) {
                throw new RuntimeException('Voice Monkey Token fehlt oder ist ungültig.');
            }
            $url = rtrim($url, '/');
            if (!str_ends_with($url, '/announce') || strtolower($parts['host']) === 'api-v2.voicemonkey.io') {
                throw new RuntimeException('Bitte die Voice Monkey V3-URL https://api-v3.voicemonkey.io/announce verwenden.');
            }
            if ($check) {
                return [substr(rtrim($url, '/'), 0, -8) . 'devices', ['Accept: application/json', 'Authorization: Bearer ' . $token], []];
            }
            $ids = $this->speechTargets($rule, $draft);
            if (!$ids || count($ids) > 10) {
                throw new RuntimeException('Bitte 1 bis 10 Lautsprecher auswählen.');
            }
            $device = count($ids) === 1 ? $ids[0] : $ids;
            $payload = ['token'=>$token, 'device'=>$device, 'speech'=>$message];
        } else {
            $key = trim($draft['key'] ?? $this->ReadPropertyString('LaMetricKey'));
            if ($key === '') {
                throw new RuntimeException('LaMetric API-Schlüssel fehlt.');
            }
            $url = rtrim($url, '/');
            if (!str_ends_with($url, '/api/v2/device/notifications')) {
                $url .= '/api/v2/device/notifications';
            }
            $headers[] = 'Authorization: Basic ' . base64_encode('dev:' . $key);
            if ($check) {
                return [substr($url, 0, -strlen('/notifications')), $headers, []];
            }
            $payload = ['model'=>['frames'=>[['text'=>$message]]]];
            if ($rule && ($icon = $this->displayIcon($rule)) !== '') {
                $payload['model']['frames'][0]['icon'] = $icon;
            }
            $cycles = (string) ($rule['DisplayCycles'] ?? 1);
            if (in_array($cycles, ['0','2','3','5','10'], true)) {
                $payload['model']['cycles'] = (int) $cycles;
            }
            $sound = $rule['DisplaySound'] ?? '';
            if ($sound !== '' && isset(self::displaySounds()[$sound])) {
                $payload['model']['sound'] = [
                    'category'=>str_starts_with($sound, 'alarm') ? 'alarms' : 'notifications',
                    'id'=>$sound, 'repeat'=>1
                ];
            }
        }
        return [$url, $headers, $payload];
    }

    private const PUSHOVER_API = 'https://api.pushover.net/1/';
    private const PUSHOVER_FIELDS = ['PushoverTitle','PushoverText','PushoverClear','PushoverPriority','PushoverSound'];
    private const PUSHOVER_SOUNDS = [
        'pushover'=>'Pushover', 'bike'=>'Bike', 'bugle'=>'Bugle', 'cashregister'=>'Cash Register',
        'classical'=>'Classical', 'cosmic'=>'Cosmic', 'falling'=>'Falling', 'gamelan'=>'Gamelan',
        'incoming'=>'Incoming', 'intermission'=>'Intermission', 'magic'=>'Magic', 'mechanical'=>'Mechanical',
        'pianobar'=>'Piano Bar', 'siren'=>'Siren', 'spacealarm'=>'Space Alarm', 'tugboat'=>'Tug Boat',
        'alien'=>'Alien Alarm', 'climb'=>'Climb', 'persistent'=>'Persistent', 'echo'=>'Pushover Echo',
        'updown'=>'Up Down', 'vibrate'=>'Nur Vibration', 'none'=>'Kein Ton'
    ];

    // The marker lets existing installations edit the label without exposing the old key in form JSON.
    private const PREVIOUS_PUSHOVER_KEY = '__previous__';

    private function pushoverRows(): array
    {
        $raw = $this->ReadPropertyString('PushoverAccounts');
        if ($raw !== '') {
            return json_decode($raw, true) ?: [];
        }
        return trim($this->ReadPropertyString('PushoverUser')) === '' ? [] : [
            ['AccountName'=>'Bisheriges Konto', 'UserKey'=>self::PREVIOUS_PUSHOVER_KEY]
        ];
    }

    private function pushoverUser(string $key): string
    {
        return trim($key === self::PREVIOUS_PUSHOVER_KEY ? $this->ReadPropertyString('PushoverUser') : $key);
    }

    private function pushoverID(string $user): string
    {
        return 'p' . hash('sha256', $user);
    }

    private function pushoverRecipients(?array &$errors = null): array
    {
        $result = [];
        $names = [];
        foreach ($this->pushoverRows() as $index => $entry) {
            $name = trim($entry['AccountName'] ?? '');
            $user = $this->pushoverUser($entry['UserKey'] ?? '');
            $id = $this->pushoverID($user);
            $error = match (true) {
                $name === '' => 'Name fehlt',
                !preg_match('/^[A-Za-z0-9]{30}$/D', $user) => 'User Key oder Group Key prüfen',
                isset($result[$id]) => 'Schlüssel bereits vorhanden',
                isset($names[strtolower($name)]) => 'Name bereits vorhanden',
                default => ''
            };
            if ($error !== '') {
                $errors[] = 'Pushover · Zeile ' . ($index + 1) . ' · ' . $error;
                continue;
            }
            $names[strtolower($name)] = true;
            $result[$id] = ['caption'=>$name, 'user'=>$user];
        }
        return $result;
    }

    private function pushoverConfigured(): bool
    {
        return preg_match('/^[A-Za-z0-9]{30}$/D', trim($this->ReadPropertyString('PushoverToken')))
            && !empty($this->pushoverRecipients());
    }

    private function pushoverError(array $rule): string
    {
        if (!$this->pushoverConfigured()) {
            return 'Pushover – API Token und Konten prüfen';
        }
        if (empty($rule['PushoverKey'])) {
            return 'Bitte mindestens ein Pushover-Konto auswählen.';
        }
        return isset($this->pushoverRecipients()[$rule['PushoverKey']]) ? '' : 'Pushover-Konto entfernt oder geändert. Auswahl prüfen.';
    }

    private function validPushoverKeys(string $token, string $user): bool
    {
        return preg_match('/^[A-Za-z0-9]{30}$/D', $token) && preg_match('/^[A-Za-z0-9]{30}$/D', $user);
    }

    public function CheckPushover(bool $Send, string $Token, string $User): string
    {
        try {
            if (trim($User) === '') {
                return 'Bitte zuerst ein Pushover-Konto markieren.';
            }
            $payload = $Send ? ['title'=>'TEST – InfoCenter', 'message'=>'Testnachricht von IP-Symcon', 'priority'=>0] : [];
            $this->pushoverRequest(trim($Token), $this->pushoverUser($User), $payload);
            return $Send ? 'Pushover – Testnachricht angenommen.' : 'Pushover – Schlüssel gültig und Ziel verfügbar.';
        } catch (Throwable $e) {
            return 'Pushover – ' . $e->getMessage();
        }
    }

    private function pushoverRequest(string $token, string $user, array $payload): void
    {
        if (!$this->validPushoverKeys($token, $user)) {
            throw new DomainException('API Token und User Key oder Group Key müssen je 30 Buchstaben oder Ziffern enthalten.');
        }
        $endpoint = $payload ? 'messages.json' : 'users/validate.json';
        $result = $this->sendJSON(self::PUSHOVER_API . $endpoint, ['Content-Type: application/json'],
            ['token'=>$token, 'user'=>$user] + $payload);
        if (($result['status'] ?? null) !== 1) {
            throw new DomainException('Anfrage abgelehnt. Schlüssel, Empfänger und Kontingent prüfen.');
        }
    }

    private function sendPushover(array $rule, string $title, string $message, bool $clear): void
    {
        if (trim($message) === '') {
            throw new DomainException('Pushover-Nachricht ist leer.');
        }
        $priority = (string) $rule['PushoverPriority'];
        if (!in_array($priority, ['-2','-1','0','1'], true)) {
            throw new DomainException('Ungültige Pushover-Priorität.');
        }
        $payload = ['title'=>$title, 'message'=>$message, 'priority'=>$clear ? min(0, (int) $priority) : (int) $priority];
        if (!$clear && $rule['PushoverSound'] !== '' && $payload['priority'] >= 0) {
            if (!isset(self::PUSHOVER_SOUNDS[$rule['PushoverSound']])) {
                throw new DomainException('Ungültiger Pushover-Ton.');
            }
            $payload['sound'] = $rule['PushoverSound'];
        }
        if ($error = $this->pushoverError($rule)) {
            throw new DomainException($error);
        }
        $user = $this->pushoverRecipients()[$rule['PushoverKey']]['user'];
        $this->pushoverRequest(trim($this->ReadPropertyString('PushoverToken')), $user, $payload);
    }

    private function voiceQuotaCaption(string $url, string $token, ?array $quota = null): string
    {
        $quota ??= json_decode($this->ReadAttributeString('VoiceQuota'), true) ?: [];
        if ($token === '' || ($quota['account'] ?? '') !== hash('sha256', rtrim($url, '/') . '|' . $token)) {
            return 'Monatskontingent · Noch keine Daten. Beim Versand oder über den Button aktualisieren.';
        }
        if ($quota['reset'] <= time()) {
            return 'Monatskontingent · Neuer Abrechnungszeitraum. Bitte Kontingent aktualisieren.';
        }
        $number = static fn(int $n): string => number_format($n, 0, ',', '.');
        $limit = $quota['limit'];
        $used = $quota['used'];
        $plan = $quota['plan'] ?? '';
        $name = match ($plan) {
            'free' => 'Free',
            'hobby' => 'Hobby',
            'ultimate' => 'Ultimate',
            'legacyFree' => 'Legacy Free',
            'legacyPro' => 'Legacy Pro',
            'legacyPaddlePro' => 'Legacy Pro (Paddle)',
            'legacyPremium' => 'Legacy Premium',
            default => $plan
        };
        return ($name !== '' ? 'Tarif · ' . $name . PHP_EOL : '')
            . 'Monatskontingent · ' . ($limit === null ? 'Unbegrenzt' : $number($limit) . ' Anfragen')
            . PHP_EOL . 'Verbraucht · ' . $number($used)
            . ($limit > 0 ? ' (' . number_format(100 * $used / $limit, 2, ',', '.') . ' %)' : '')
            . PHP_EOL . 'Verbleibend · ' . ($limit === null ? 'Unbegrenzt' : $number($quota['remaining']))
            . PHP_EOL . 'Zurücksetzung · ' . date('d.m.Y H:i', $quota['reset']) . ' Uhr'
            . PHP_EOL . 'Stand · ' . date('d.m.Y H:i:s', $quota['updated']) . ' Uhr';
    }

    public function RefreshVoiceQuota(string $URL, string $Token): string
    {
        $url = rtrim(trim($URL), '/');
        $token = trim($Token);
        try {
            [$devices, $headers] = $this->externalRequest(self::SPEECH, '', true, ['url'=>$url, 'key'=>$token]);
            $result = $this->sendJSON(substr($devices, 0, -strlen('devices')) . 'usage', $headers, []);
            $data = $result['data'] ?? null;
            if (($result['success'] ?? false) !== true || !is_array($data)
                || !array_key_exists('limit', $data) || !array_key_exists('remaining', $data)
                || !is_int($data['used'] ?? null) || $data['used'] < 0
                || !is_string($data['periodEnd'] ?? null) || !preg_match('/^\d{4}-\d{2}-\d{2}T/', $data['periodEnd'])
                || ($reset = strtotime($data['periodEnd'])) <= time()) {
                throw new UnexpectedValueException();
            }
            $limit = $data['limit'];
            $remaining = $data['remaining'];
            if ($limit === null ? $remaining !== null : (!is_int($limit) || $limit < 0
                || $remaining !== max(0, $limit - $data['used']))) {
                throw new UnexpectedValueException();
            }
            $quota = ['account'=>hash('sha256', $url . '|' . $token), 'updated'=>time(), 'reset'=>$reset,
                'limit'=>$limit, 'used'=>$data['used'], 'remaining'=>$remaining];
            if (is_string($data['plan'] ?? null) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $data['plan'])) {
                $quota['plan'] = $data['plan'];
            }
            $caption = $this->voiceQuotaCaption($url, $token, $quota);
            if ($token === trim($this->ReadPropertyString('VoiceToken'))
                && $url === rtrim(trim($this->ReadPropertyString('VoiceURL')), '/')) {
                $this->WriteAttributeString('VoiceQuota', json_encode($quota, JSON_THROW_ON_ERROR));
            } else {
                $caption .= PHP_EOL . 'Vorschau für die noch nicht gespeicherten Zugangsdaten';
            }
            $this->UpdateFormField('VoiceQuotaInfo', 'caption', $caption);
            return '';
        } catch (Throwable $e) {
            return 'Voice Monkey – Kontingent konnte nicht abgerufen werden. URL, Token und Verbindung prüfen.';
        }
    }

    private function quotaCaption(string $token, ?array $quota = null): string
    {
        $quota ??= json_decode($this->ReadAttributeString('PushoverQuota'), true) ?: [];
        if ($token === '' || ($quota['account'] ?? '') !== hash('sha256', $token)) {
            return 'Monatskontingent · Noch keine Daten. Beim Versand oder über den Button aktualisieren.';
        }
        if ($quota['reset'] <= time()) {
            return 'Monatskontingent · Neuer Abrechnungszeitraum. Bitte Kontingent aktualisieren.';
        }
        $used = $quota['limit'] - $quota['remaining'];
        $number = static fn(int $n): string => number_format($n, 0, ',', '.');
        return 'Monatskontingent · ' . $number($quota['limit']) . ' Nachrichten'
            . PHP_EOL . 'Verbraucht · ' . $number($used) . ' (' . number_format(100 * $used / $quota['limit'], 2, ',', '.') . ' %)'
            . PHP_EOL . 'Verbleibend · ' . $number($quota['remaining'])
            . PHP_EOL . 'Zurücksetzung · ' . date('d.m.Y H:i', $quota['reset']) . ' Uhr'
            . PHP_EOL . 'Stand · ' . date('d.m.Y H:i:s', $quota['updated']) . ' Uhr';
    }

    private function updatePushoverQuota(string $token, array $data): bool
    {
        $quota = ['account'=>hash('sha256', $token), 'updated'=>time()];
        foreach (['limit','remaining','reset'] as $field) {
            $value = $data[$field] ?? null;
            if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]+$/D', (string) $value)) {
                return false;
            }
            $quota[$field] = (int) $value;
        }
        if ($quota['limit'] < 1 || $quota['remaining'] > $quota['limit'] || $quota['reset'] <= time()) {
            return false;
        }
        // An unsaved token may be tested without replacing the saved account's statistics.
        $caption = $this->quotaCaption($token, $quota);
        if ($token === trim($this->ReadPropertyString('PushoverToken'))) {
            $this->WriteAttributeString('PushoverQuota', json_encode($quota, JSON_THROW_ON_ERROR));
        } else {
            $caption .= PHP_EOL . 'Vorschau für den noch nicht gespeicherten API Token';
        }
        $this->UpdateFormField('PushoverQuotaInfo', 'caption', $caption);
        return true;
    }

    public function RefreshPushoverQuota(string $Token): string
    {
        $token = trim($Token);
        if (!preg_match('/^[A-Za-z0-9]{30}$/D', $token)) {
            return 'Bitte einen gültigen Pushover API Token eingeben.';
        }
        try {
            $result = $this->sendJSON(self::PUSHOVER_API . 'apps/limits.json?token=' . rawurlencode($token),
                ['Accept: application/json'], []);
            if (($result['status'] ?? 1) === 1 && $this->updatePushoverQuota($token, $result)) {
                return '';
            }
        } catch (Throwable $e) {
            // Never expose the request URL containing the API token.
        }
        return 'Pushover-Kontingent konnte nicht abgerufen werden. API Token und Verbindung prüfen.';
    }

    private function readPushoverHeaders(string $token, array $lines): void
    {
        $data = [];
        foreach ($lines as $line) {
            if (preg_match('/^X-Limit-App-(Limit|Remaining|Reset):\s*([0-9]+)\s*$/iD', $line, $match)) {
                $data[strtolower($match[1])] = $match[2];
            }
        }
        try {
            $this->updatePushoverQuota($token, $data);
        } catch (Throwable $e) {
            // A display error must never trigger a second delivery.
            $this->SendDebug('Pushover', 'Kontingentanzeige konnte nicht aktualisiert werden.', 0);
        }
    }

    protected function httpResponse(string $url, array $headers, array $payload): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL fehlt.');
        }
        $handle = curl_init($url);
        if ($payload) {
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR)
            ]);
        }
        curl_setopt_array($handle, [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => 1500,
            CURLOPT_TIMEOUT_MS => 4000
        ]);
        $quotaHeaders = [];
        if ($url === self::PUSHOVER_API . 'messages.json') {
            curl_setopt($handle, CURLOPT_HEADERFUNCTION, static function ($handle, string $line) use (&$quotaHeaders): int {
                if (stripos($line, 'X-Limit-App-') === 0) {
                    $quotaHeaders[] = $line;
                }
                return strlen($line);
            });
        }
        $response = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);
        return [$status, $response, $quotaHeaders];
    }

    protected function sendJSON(string $url, array $headers, array $payload): array
    {
        [$status, $response, $quotaHeaders] = $this->httpResponse($url, $headers, $payload);
        // One usage lookup per announcement, including partial deliveries. Never retry a send for a quota failure.
        if (isset($payload['speech'], $payload['token']) && str_ends_with($url, '/announce')
            && (($status >= 200 && $status < 300) || ($status === 429 && str_contains((string) $response, 'MONTHLY_QUOTA_EXCEEDED')))) {
            $this->RefreshVoiceQuota($url, $payload['token']);
        }
        if ($url === self::PUSHOVER_API . 'messages.json' && $quotaHeaders && ($status === 200 || $status === 429)) {
            $this->readPushoverHeaders($payload['token'], $quotaHeaders);
        }
        if (str_starts_with($url, self::PUSHOVER_API) && $status >= 400 && $status < 500) {
            throw new DomainException($status === 429 ? 'Pushover-Kontingent erschöpft (HTTP 429).'
                : 'Pushover hat die Anfrage abgelehnt (HTTP ' . $status . '). Schlüssel und Empfänger prüfen.');
        }
        if (in_array($status, [401,403], true)) {
            $local = in_array('Accept: application/json', $headers, true) && str_contains($url, '/api/v2/device');
            throw new RuntimeException($local
                ? 'LaMetric – Zugriff abgelehnt (HTTP ' . $status . '). Geräte-IP und Device API Key unter My Devices prüfen.'
                : 'Voice Monkey – Zugriff abgelehnt (HTTP ' . $status . '). Token und Berechtigungen prüfen.');
        }
        if ($response === false || $status < 200 || $status >= 300) {
            throw new RuntimeException($status ? 'HTTP-Fehler ' . $status : 'Verbindung fehlgeschlagen.');
        }
        $result = json_decode($response, true);
        return is_array($result) ? $result : [];
    }

    public function CheckOutput(bool $Voice, string $Draft = '{}'): string
    {
        try {
            $draft = json_decode($Draft, true, 512, JSON_THROW_ON_ERROR);
            $result = $this->sendJSON(...$this->externalRequest($Voice ? self::SPEECH : self::DISPLAY, '', true, $draft));
            if (!$Voice) {
                return !empty($result['serial_number']) || !empty($result['model'])
                    ? 'LaMetric – Schlüssel OK. Gerät erreichbar.' : 'LaMetric – Gerät konnte nicht bestätigt werden.';
            }
            if (($result['success'] ?? false) !== true || !is_array($result['data'] ?? null)) {
                return 'Voice Monkey – Token oder Gerätezugriff nicht bestätigt.';
            }
            $rows = [];
            foreach ($result['data'] as $device) {
                $id = trim((string) ($device['id'] ?? ''));
                if (($device['capability'] ?? '') !== 'speakers' || $id === '' || str_contains($id, ',')) {
                    continue;
                }
                $rows[$id] = ['DeviceID'=>$id, 'Speaker'=>trim((string) ($device['name'] ?? '')) ?: $id];
            }
            $missing = count(array_diff_key($this->speakerOptions(), $rows));
            $this->UpdateFormField('VoiceSpeakers', 'values', json_encode(array_values($rows), JSON_THROW_ON_ERROR));
            return 'Voice Monkey – Token OK. ' . count($rows) . ' Lautsprecher gefunden.' .
                ($missing ? ' Nicht mehr gefunden: ' . $missing . '. Melder prüfen und Geräteliste übernehmen.' : '');
        } catch (Throwable $e) {
            return 'Prüfung fehlgeschlagen – ' . $e->getMessage();
        }
    }

    private function deliverExternal(int $id, string $message, array $draft = [], array $rule = []): string
    {
        $result = $this->sendJSON(...$this->externalRequest($id, $message, false, $draft, $rule));
        if ($id === self::SPEECH && ($result['data'] ?? '') === 'PARTIAL') {
            $ok = count(array_filter($result['devices'] ?? [], static fn($d) => ($d['ok'] ?? false) === true));
            return 'Voice Monkey – nur ' . $ok . ' von ' . count($this->speechTargets($rule, $draft)) . ' Lautsprechern bestätigt.';
        }
        $ok = $id === self::SPEECH ? ($result['success'] ?? false) === true : isset($result['success']['id']);
        if (!$ok) {
            throw new RuntimeException('Ausgabe nicht bestätigt.');
        }
        return '';
    }

    public function TestOutput(bool $Voice, string $Draft = '{}'): string
    {
        $id = $Voice ? self::SPEECH : self::DISPLAY;
        try {
            $partial = $this->deliverExternal($id, 'Hallo, dies ist eine Testnachricht vom InfoCenter.', json_decode($Draft, true, 512, JSON_THROW_ON_ERROR));
            if ($Voice) {
                return $partial ?: '✅ Voice Monkey – Testansage erfolgreich übermittelt.';
            }
            return $this->destinationName($id) . ' – Testnachricht angenommen.';
        } catch (Throwable $e) {
            return 'Test fehlgeschlagen – ' . $e->getMessage();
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

    private function smsError(array $r): string
    {
        if (!$this->smsGateway($r)) {
            return 'Bitte eine aktive SMS-Instanz im Melder wählen. Unter Nachrichtenkanäle → SMS lassen sich Instanzen aktivieren.';
        }
        if (empty($r['SMSKey'])) {
            return 'Im Melder mindestens einen SMS-Empfänger einschalten.';
        }
        if (!isset($this->smsRecipients()[$r['SMSKey']])) {
            return 'SMS-Nummer geändert oder entfernt. Empfänger im Melder neu auswählen.';
        }
        return trim($r['SMSText']) === '' ? 'SMS-Text fehlt.' : '';
    }

    private function sendSMS(array $r, string $message): void
    {
        if ($error = $this->smsError($r)) {
            throw new RuntimeException($error);
        }
        if ($message === '') {
            throw new RuntimeException('SMS-Text ist leer.');
        }
        $number = $this->smsRecipients()[$r['SMSKey']]['number'];
        try {
            $result = SMS_Send($this->smsGateway($r), $number, $message);
        } catch (Throwable $e) {
            throw new RuntimeException('SMS-Versand fehlgeschlagen.');
        }
        if ($result !== true && (!is_string($result) || in_array(strtolower(trim($result)), ['', '0', 'false'], true))) {
            throw new RuntimeException('SMS-Versand nicht bestätigt.');
        }
    }

    private function mailError(array $r): string
    {
        if (!$r['MailID'] && $this->enabledIDs('Mail')) {
            return 'Bitte im Melder mindestens eine aktive SMTP-Instanz einschalten.';
        }
        if ($this->channel((int) $r['MailID']) !== 'SMTP') {
            return 'Bitte unter Nachrichtenkanäle → E-Mail (SMTP) eine gültige SMTP-Instanz auswählen und übernehmen.';
        }
        return trim($r['MailSubject']) === '' || trim($r['MailText']) === '' ? 'Betreff und E-Mail-Text angeben.' : '';
    }

    private function conditions(array $r): array
    {
        if (($r['GateRows'] ?? '') !== '') {
            $rows = is_array($r['GateRows']) ? $r['GateRows'] : json_decode($r['GateRows'], true);
            if (!is_array($rows) || !array_is_list($rows)) {
                return [['GateID'=>0,'GateOp'=>'Ein','GateValue'=>'']];
            }
        } else {
            // A saved empty list must never restore the former single condition.
            $rows = !empty($r['GateID']) ? [$r] : [];
        }
        $result = [];
        foreach ($rows as $row) {
            if (!empty($row['GateState']) && $row['GateOp'] === '=') {
                $row['GateOp'] = $row['GateState'];
                $row['GateValue'] = '';
            }
            $result[] = ['GateID'=>(int) ($row['GateID'] ?? 0), 'GateOp'=>(string) ($row['GateOp'] ?? 'Ein'),
                'GateValue'=>(string) ($row['GateValue'] ?? '')];
            if (!empty($row['GateState']) && $row['GateOp'] === '!=') {
                $result[count($result)-1]['GateState'] = $row['GateState'];
            }
        }
        return $result;
    }

    private function gateError(array $r): string
    {
        $rows = $this->conditions($r);
        foreach ($rows as $index => $row) {
            if ($error = $this->conditionError($row)) {
                return 'Bedingung ' . ($index + 1) . ' – ' . $error;
            }
        }
        return '';
    }

    private function conditionError(array $r): string
    {
        $id = (int) $r['GateID'];
        if (!$id || !IPS_VariableExists($id)) {
            return 'Variable fehlt.';
        }
        $op = $r['GateOp'];
        $states = array_column($this->stateOptions(IPS_GetVariable($id)), 'value');
        if (in_array($op, $states, true)) {
            return '';
        }
        if (!empty($r['GateState']) && in_array($op, ['=','!='], true)) {
            return in_array($r['GateState'], $states, true) ? '' : 'Zustand der Zusatzbedingung prüfen.';
        }
        if (!in_array($op, array_column($this->choices($id), 'value'), true)) {
            return 'Vergleich der Zusatzbedingung prüfen.';
        }
        if ($this->needsLimit($op) && !$this->validLimit(IPS_GetVariable($id), $op, $r['GateValue'])) {
            return 'Vergleichswert der Zusatzbedingung prüfen.';
        }
        return '';
    }

    private function gateOpen(array $r): bool
    {
        $rows = $this->conditions($r);
        if (!$rows) {
            return true;
        }
        $any = ($r['GateMode'] ?? 'all') === 'any';
        foreach ($rows as $row) {
            if ($this->conditionMet($row) === $any) {
                return $any;
            }
        }
        return $rows && !$any;
    }

    private function conditionMet(array $r): bool
    {
        $id = $r['GateID'];
        if (!$id || !IPS_VariableExists($id) || !(IPS_GetVariable($id)['VariableUpdated'] ?? 1)) {
            return false;
        }
        $value = GetValue($id);
        $compare = ['Op'=>$r['GateOp'], 'Limit'=>$r['GateValue'], 'Source'=>$id, 'State'=>$r['GateState'] ?? ''];
        $this->normalizeStatus($compare);
        return $value !== null && $this->matches($compare, $value);
    }

    private function normalizeStatus(array &$r): void
    {
        $state = $r['State'] ?? '';
        unset($r['State']);
        $negative = false;
        if ($state !== '' && in_array($r['Op'], ['=', '!='], true)) {
            $negative = $r['Op'] === '!=';
            $r['Op'] = $state;
            if (in_array($state, ['Ein','Aus'], true)) {
                $r['Op'] = $negative ? ($state === 'Ein' ? 'Aus' : 'Ein') : $state;
                $r['Limit'] = '';
                return;
            }
        }
        if (!str_starts_with($r['Op'], 'Status ')) {
            return;
        }
        $r['Limit'] = substr($r['Op'], 7);
        $r['Op'] = $negative ? '!=' : '=';
        $r['BatteryMode'] = 'Manuell';
        $id = (int) $r['Source'];
        if ($id && IPS_VariableExists($id)) {
            $this->labelsFor(IPS_GetVariable($id), null, $ranges);
            if (isset($ranges[$r['Limit']])) {
                $r['Op'] = $negative ? 'Ausserhalb' : 'Bereich';
            }
        }
    }

    private function comparisonLabels(array $variable, mixed $current = null): array
    {
        $labels = $this->labelsFor($variable, $current);
        return $variable['VariableType'] === 0 ? $labels + [0=>'Aus', 1=>'Ein'] : $labels;
    }

    private function validLimit(array $variable, string $op, string $limit): bool
    {
        $equality = in_array($op, ['=', '!='], true);
        if ($variable['VariableType'] === 3) {
            return $equality;
        }
        $number = str_replace(',', '.', $limit);
        if (is_numeric($number)) {
            return $variable['VariableType'] !== 0 || ($equality && in_array((float) $number, [0.0, 1.0], true));
        }
        return $equality && in_array($limit, $this->comparisonLabels($variable), true);
    }

    private function errorFor(array $r): string
    {
        if (!IPS_VariableExists((int) $r['Source'])) {
            return 'Variable fehlt';
        }
        if ($error = $this->gateError($r)) {
            return $error;
        }
        if ($r['Finish'] && ($r['BatteryMode'] !== 'Manuell' || !is_numeric($r['FinishMinutes'])
            || $r['FinishMinutes'] < 0 || $r['FinishMinutes'] > 1440)) {
            return 'Fertigmelder benötigt einen manuellen Vergleich und 0 bis 1440 Minuten';
        }
        if (!$r['AutoPush'] && $r['GroupName'] === '') {
            return 'Für reine Anzeige eine Gruppe wählen';
        }
        if ($r['AutoPush'] && $r['Target'] === self::PUSHOVER) {
            if ($error = $this->pushoverError($r)) {
                return $error;
            }
        } elseif ($r['AutoPush'] && $r['Target'] === self::SMS) {
            if ($error = $this->smsError($r)) {
                return $error;
            }
        } elseif ($r['AutoPush'] && $r['Target'] === self::MAIL) {
            if ($error = $this->mailError($r)) {
                return $error;
            }
        } elseif ($r['AutoPush'] && $r['Target'] < 0) {
            try {
                $this->externalRequest($r['Target'], '', false, [], $r);
            } catch (Throwable $e) {
                return $e->getMessage();
            }
        } elseif ($r['AutoPush'] && !in_array($this->channel($r['Target']), ['VISU', 'WFC'], true)) {
            return 'Globale Ziel-Visu auswählen (Kachel oder WebFront)';
        }
        $type = IPS_GetVariable((int) $r['Source'])['VariableType'];
        if ($r['Op'] === '100 %') {
            return $r['Finish'] && in_array($type, [1,2], true) ? '' : 'Für 100 % eine numerische Fortschrittsvariable wählen.';
        }
        if ($r['Op'] === 'Intervall') {
            if ($r['Finish'] || $r['BatteryMode'] !== 'Manuell' || !in_array($type, [1,2], true)) {
                return 'Intervall benötigt einen Messwert ohne Fertig- oder Batterieauswertung.';
            }
            return filter_var($r['IntervalMinutes'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>1440]])
                ? '' : 'Intervall von 1 bis 1440 Minuten wählen.';
        }
        if ($r['BatteryMode'] !== 'Manuell') {
            if (!in_array($type, [1, 2], true)) {
                return 'Batterieauswertung benötigt eine Zahl';
            }
            if ($r['BatteryMode'] === 'Batteriestufen') {
                return is_numeric($r['StageEmpty']) && is_numeric($r['Limit']) && $r['StageEmpty'] <= $r['Limit']
                    ? '' : 'Batteriestufen prüfen';
            }
            if ($this->missingVoltageGroup($r)) {
                return 'Bitte Gesamt-Nennspannung auswählen';
            }
            [$low, $empty] = $this->thresholds($r);
            return $empty < $low ? '' : 'Die Alarmschwelle muss unter der Warnschwelle liegen.';
        }
        if (in_array($r['Op'], ['Ein', 'Aus'], true)) {
            return $type === 0 ? '' : 'Ein/Aus benötigt eine Ja/Nein-Variable';
        }
        if ($type === 3) {
            return in_array($r['Op'], ['=', '!='], true) ? '' : 'Text nur mit = oder != vergleichen';
        }
        return $this->validLimit(IPS_GetVariable((int) $r['Source']), $r['Op'], $r['Limit'])
            ? '' : 'Zahl oder gültige Zustandsbezeichnung eingeben';
    }

    public function CheckRules(): string
    {
        $errors = $this->ruleErrors($count);
        return $errors ?: ($count === 1 ? '1 aktiver Melder' : $count . ' aktive Melder') . ' geprüft. Keine Fehler.';
    }

    private function ruleErrors(?int &$count = null): string
    {
        $errors = [];
        $rows = [];
        foreach ($this->rules() as $i => $r) {
            $rows[$i] = true;
            if ($error = $this->errorFor($r)) {
                $errors[] = 'Zeile ' . ($i + 1) . ' / ' . $this->destinationName($r['Target'], $r['MailID'], $r['PushoverKey'] ?? $r['SMSKey']) . ' – ' . $error;
            }
        }
        $count = count($rows);
        return implode(PHP_EOL, $errors);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $lock = 'InfoCenter.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            throw new RuntimeException('InfoCenter – Übernahme während der Auswertung nicht möglich.');
        }
        try {
            $this->configureMonitoring();
            $this->SetTimerInterval('Delivery', $this->ReadAttributeString('Outbox') === '[]' ? 0 : 100);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function configureMonitoring(): void
    {
        // Symcon 8.1–9.0 only support the standard HTML tile.
        if (!defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN')
            || !$this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN)) {
            $this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML);
        }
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
        $oldRows = json_decode($this->ReadPropertyString('Rules'), true) ?? [];
        foreach ($this->rules() as $index => $r) {
            if ($this->errorFor($r)) {
                $valid = false;
                continue;
            }
            $key = $this->keyFor($r);
            $legacy = array_intersect_key($oldRows[$index], array_flip(['Delay','Cooldown','Repeat','From','Until','Presence','Away']));
            $keep[$key] = $history[$key] ?? $history[$this->keyFor($r + $legacy)] ?? [];
            // Early water groups stored their type only in the group name.
            $previousKind = $oldRows[$index]['SensorKind'] ?? 'Messwert';
            if (!$keep[$key] && $previousKind !== $r['SensorKind']
                && in_array($oldRows[$index]['GroupName'] ?? '', self::OLD_SENSOR_GROUPS, true)) {
                $old = ['SensorKind'=>$previousKind] + $r;
                $keep[$key] = $history[$this->keyFor($old)] ?? $history[$this->keyFor($old + $legacy)] ?? [];
            }
            // Preserve sent flags when saving the unified template.
            if ($r['Body'] === '{meldung}' && !isset($history[$key])) {
                foreach (self::OLD_BATTERY_TEXTS as $oldBody) {
                    $old = ['Body'=>$oldBody] + $r;
                    $oldKey = $this->keyFor($old);
                    if (isset($history[$oldKey])) {
                        $keep[$key] = $history[$oldKey];
                        break;
                    }
                }
            }
            if ($r['Op'] === 'Intervall' && $this->gateOpen($r)) {
                $keep[$key]['next'] ??= time() + 60 * (int) $r['IntervalMinutes'];
            }
            if ($r['Finish']) {
                $source = (int) $r['Source'];
                if (!isset($keep[$key]['armed']) && $this->communicationError($source, $this->reachabilityMap([$source])) === '') {
                    $keep[$key]['armed'] = $this->runningState($r, GetValue($source));
                }
            }
            if ($r['Target'] > 0) {
                $refs[$r['Target']] = true;
            }
            if ($r['Target'] === self::SMS) {
                if ($gateway = $this->smsGateway($r)) {
                    $refs[$gateway] = true;
                }
            }
            if ($r['Target'] === self::MAIL) {
                $refs[(int) $r['MailID']] = true;
            }
            if ($r['UseGate']) {
                foreach ($this->conditions($r) as $condition) {
                    $watch[$condition['GateID']] = true;
                }
            }
            $watch[$r['Source']] = true;
        }
        foreach ($watch + $refs as $id => $_) {
            $this->RegisterReference((int) $id);
            if (isset($watch[$id])) {
                $this->RegisterMessage((int) $id, VM_UPDATE);
            }
        }
        $names = json_decode($this->ReadAttributeString('SourceNames'), true) ?: [];
        $configured = [];
        foreach ($oldRows as $row) {
            $id = (int) ($row['Source'] ?? 0);
            if ($id && !empty($row['Enabled'])) {
                $configured[$id] = IPS_VariableExists($id) ? $this->deviceLabel($id) : ($names[$id] ?? 'Melder');
            }
        }
        $this->WriteAttributeString('SourceNames', json_encode($configured));
        $this->SetBuffer('Reachability', json_encode($this->reachabilityMap(array_keys($configured))));
        $this->WriteAttributeString('History', json_encode($keep));
        $this->refreshTile(true);
        $this->UpdateFormField('VoiceQuotaInfo', 'caption', $this->voiceQuotaCaption(trim($this->ReadPropertyString('VoiceURL')), trim($this->ReadPropertyString('VoiceToken'))));
        $this->UpdateFormField('PushoverQuotaInfo', 'caption', $this->quotaCaption(trim($this->ReadPropertyString('PushoverToken'))));
        $this->SetTimerInterval('Check', $configured ? self::CHECK_SECONDS * 1000 : 0);
        $this->SetStatus($valid ? 102 : 201);
        $errors = trim(($valid ? '' : $this->ruleErrors()) . PHP_EOL . $this->recipientErrors());
        $this->UpdateFormField('RuleErrors', 'visible', $errors !== '');
        $this->UpdateFormField('RuleErrors', 'caption', $errors);
    }

    private function keyFor(array $r): string
    {
        unset($r['State']);
        if (($r['Target'] ?? 0) === self::PUSHOVER) {
            $r['PushoverRecipient'] = $this->pushoverRecipients()[$r['PushoverKey'] ?? '']['user'] ?? '';
        }
        unset($r['ToPushover'], $r['PushoverSelection'], $r['PushoverKey']);
        foreach (self::PUSHOVER_FIELDS as $field) {
            unset($r[$field]);
        }
        unset($r['SMSGateway'], $r['ToSMS'], $r['SMSSelection'], $r['SMSText'], $r['SMSClear']);
        if (($r['Target'] ?? 0) !== self::SMS) {
            unset($r['SMSKey']);
        }
        unset($r['ToMail'], $r['MailSelection'], $r['MailSubject'], $r['MailText'], $r['MailClear']);
        if (($r['Target'] ?? 0) !== self::MAIL) {
            unset($r['MailID']);
        }
        if (($r['Op'] ?? '') !== 'Intervall') {
            unset($r['IntervalMinutes']);
        }
        if (empty($r['UseGate']) || !isset($r['Target'])) {
            unset($r['UseGate'], $r['GateID'], $r['GateOp'], $r['GateValue'], $r['GateSend'], $r['GateRows'], $r['GateMode']);
        } else {
            // Preserve existing history keys for rules that already gated delivery.
            $r['GateSend'] = true;
            $conditions = $this->conditions($r);
            if (count($conditions) === 1) {
                $r = $conditions[0] + $r;
                unset($r['GateRows'], $r['GateMode']);
            } else {
                unset($r['GateID'], $r['GateOp'], $r['GateValue']);
                $r['GateRows'] = $conditions;
            }
        }
        if (($r['SensorKind'] ?? '') === 'Messwert') {
            unset($r['SensorKind']);
        }
        unset($r['DeviceLabel'], $r['Timing'], $r['GroupName'], $r['CustomGroup'], $r['AutoPush'], $r['DisplayIcon'], $r['DisplayIconID'], $r['DisplayCycles'], $r['DisplaySound'], $r['DisplayText'], $r['DisplayClear'], $r['SpeechText'], $r['SpeechClear']);
        if (($r['Body'] ?? '') === '{meldung}') {
            $r['Body'] = '{name} meldet {wert}';
        }
        // Routing changes must not restart an active rule.
        for ($i = 1; $i <= 10; $i++) {
            unset($r['VoiceTarget'.$i]);
        }
        if (empty($r['Finish'])) {
            unset($r['Finish'], $r['FinishMinutes']);
        } elseif (!in_array($r['Op'], ['<','<='], true)) {
            unset($r['FinishMinutes']);
        }
        if ($r['BatteryMode'] === 'Manuell') {
            unset($r['BatteryMode'], $r['StageEmpty']);
        }
        if (!str_starts_with($r['BatteryMode'] ?? '', 'Volt')) {
            unset($r['CellType']);
        }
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
        $lock = 'InfoCenter.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            return;
        }
        try {
            $batch = null;
            $old = $this->ReadAttributeString('History');
            $history = json_decode($old, true);
            foreach ($this->rules() as $i => $r) {
                $id = (int) $r['Source'];
                if ((!$r['AutoPush'] && !$r['Finish'] && $r['Op'] !== 'Intervall') || ($sender && $sender !== $id && (!$r['UseGate'] || !in_array($sender, array_column($this->conditions($r), 'GateID'), true)))) {
                    continue;
                }
                $key = $this->keyFor($r);
                if (!isset($history[$key]) || $this->errorFor($r)) {
                    continue;
                }
                try {
                    if ($r['UseGate'] && !$this->gateOpen($r)) {
                        $history[$key] = [];
                        continue;
                    }
                    if ($r['Op'] === 'Intervall') {
                        // Updates can open or close the gate. Only the periodic check publishes a reading.
                        if ($sender) {
                            $history[$key]['next'] ??= time() + 60 * (int) $r['IntervalMinutes'];
                            continue;
                        }
                        unset($history[$key]['tile']);
                    }
                    if (($r['Finish'] || $r['Op'] === 'Intervall') && $this->communicationError($id, json_decode($this->GetBuffer('Reachability'), true) ?: []) !== '') {
                        unset($history[$key]['belowSince']);
                        continue;
                    }
                    $current = $sender === $id ? $value : GetValue($id);
                    $this->step($r, $history[$key], $current, time(), $key, $batch);
                } catch (Throwable $e) {
                    $history[$key]['retry'] = time() + 300;
                    $this->LogMessage('Zeile ' . ($i + 1) . ' / ' . $this->destinationName($r['Target'], $r['MailID'], $r['PushoverKey'] ?? $r['SMSKey']) . ' – ' . $e->getMessage(), KL_ERROR);
                }
            }
            if ($batch !== null && count($batch['jobs']) > $batch['original']) {
                $this->WriteAttributeString('Outbox', json_encode($batch['jobs'], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
                if ($batch['original'] === 0) {
                    $this->SetTimerInterval('Delivery', 100);
                }
            }
            $new = json_encode($history);
            if ($old !== $new) {
                $this->WriteAttributeString('History', $new);
            }
            $this->refreshTile();
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function matches(array $r, mixed $v): bool
    {
        $op = $r['Op'];
        if ($op === '100 %') {
            return $this->validProgress($v) && $v == 100;
        }
        if ($op === 'Ein' || $op === 'Aus') {
            return $v === ($op === 'Ein');
        }
        $limit = (string) $r['Limit'];
        if ($op === 'Bereich' || $op === 'Ausserhalb') {
            $this->labelsFor(IPS_GetVariable((int) $r['Source']), null, $ranges);
            return isset($ranges[$limit]) && (($v >= $limit && $v <= $ranges[$limit]) === ($op === 'Bereich'));
        }
        $number = str_replace(',', '.', $limit);
        if (!is_string($v) && is_numeric($number)) {
            $threshold = (float) $number;
            return match ($op) {
                '=' => (float) $v === $threshold, '!=' => (float) $v !== $threshold,
                '>' => $v > $threshold, '<' => $v < $threshold,
                '>=' => $v >= $threshold, '<=' => $v <= $threshold,
                default => false
            };
        }
        if (!in_array($op, ['=', '!='], true)) {
            return false;
        }
        if ($v === $limit) {
            return $op === '=';
        }
        $labels = $this->comparisonLabels(IPS_GetVariable((int) $r['Source']), $v);
        if (!is_string($v) && !in_array($limit, $labels, true)) {
            return false;
        }
        // A raw code takes precedence over the same caption on another value.
        $key = (string) (is_bool($v) ? (int) $v : $v);
        $equal = !array_key_exists($limit, $labels) && ($labels[$key] ?? null) === $limit;
        return $op === '=' ? $equal : !$equal;
    }

    private function condition(array $r, mixed $value): ?array
    {
        if ($r['Op'] === '100 %' && !$this->validProgress($value)) {
            return null;
        }
        $empty = false;
        if ($r['BatteryMode'] === 'Batteriestufen') {
            $empty = $value == $r['StageEmpty'];
            $active = $value >= $r['StageEmpty'] && $value <= $r['Limit'];
        } elseif ($r['BatteryMode'] !== 'Manuell') {
            $limits = $this->thresholds($r);
            if ($limits === null) {
                return null;
            }
            [$low, $floor] = $limits;
            $scale = str_starts_with($r['BatteryMode'], 'Matter') ? 2 : 1;
            if ($value < 0 || (!str_starts_with($r['BatteryMode'], 'Volt') && $value > 100 * $scale)) {
                return null;
            }
            $empty = $value <= $floor;
            $active = $value < $low;
        } else {
            $active = $r['Op'] === 'Intervall' || $this->matches($r, $value);
        }
        return [$active, $empty];
    }

    private function runningState(array $r, mixed $value): bool
    {
        if ($r['Op'] === '100 %') {
            return $this->validProgress($value) && $value > 0 && $value < 100;
        }
        if ($this->matches($r, $value)) {
            return false;
        }
        if (!in_array($r['Op'], ['=', 'Bereich'], true)) {
            return true;
        }
        $labels = $this->labelsFor(IPS_GetVariable((int) $r['Source']), $value);
        $running = preg_grep('/^(läuft|aktiv|in betrieb|running|in progress|gestartet)$/iu', $labels);
        return !$running || isset($running[(string) (is_bool($value) ? (int) $value : $value)]);
    }

    private function step(array $r, array &$s, mixed $value, int $now, string $key, ?array &$batch): void
    {
        $route = $this->routeHash($r);
        if ($r['Op'] === 'Intervall') {
            $seconds = 60 * (int) $r['IntervalMinutes'];
            $s['next'] ??= $now + $seconds;
            if ($now >= max($s['next'], $s['retry'] ?? 0) && is_numeric($value)) {
                if (!isset($s['retry'])) {
                    $s['tile'] = ['value'=>$value, 'until'=>microtime(true) + self::CHECK_SECONDS];
                }
                if ($r['AutoPush']) {
                    $this->enqueue($batch, $this->renderOutput($r, $r['Body'], $value, false), false, $key, $route);
                }
                $s['next'] = $now + $seconds;
                unset($s['retry']);
            }
            return;
        }
        $condition = $this->condition($r, $value);
        if ($condition === null) {
            return;
        }
        [$active, $empty] = $condition;
        if ($r['Finish']) {
            // Some devices reset directly to zero. Keep the completed cycle until the next run.
            if ($r['Op'] === '100 %' && $value == 0 && !empty($s['ready'])) {
                return;
            }
            if (!$active) {
                $running = $this->runningState($r, $value);
                if ($running && (empty($s['armed']) || !empty($s['ready']))) {
                    $s['started'] = $now;
                    unset($s['ended'], $s['retry']);
                }
                if ($running || !empty($s['ready']) || $r['Op'] === '100 %') {
                    $s['armed'] = $running;
                    if (!$running) {
                        unset($s['started'], $s['ended']);
                    }
                }
                unset($s['belowSince'], $s['ready']);
            } elseif (empty($s['armed'])) {
                return;
            } else {
                $s['belowSince'] ??= $now;
                $delay = in_array($r['Op'], ['<','<='], true) ? 60 * (int) $r['FinishMinutes'] : 0;
                if ($now - $s['belowSince'] < $delay) {
                    return;
                }
                $s['ended'] ??= $s['belowSince'];
                $s['ready'] = true;
            }
            if (!$r['AutoPush']) {
                return;
            }
        }
        if ($r['Finish']) {
            $r['Timing'] = $s;
        }
        if (!$active) {
            $clear = match ($r['Target']) {
                self::DISPLAY => $r['DisplayClear'],
                self::SPEECH => $r['SpeechClear'],
                self::MAIL => $r['MailClear'],
                self::SMS => $r['SMSClear'],
                self::PUSHOVER => $r['PushoverClear'],
                default => $r['Clear']
            };
            if (!empty($s['rejected'])) {
                unset($s['sent'], $s['rejected']);
            }
            if (!empty($s['sent']) && trim($clear)) {
                if ($r['Finish']) {
                    // A failed reset notification must not suppress the next completed cycle.
                    unset($s['sent'], $s['retry'], $s['empty']);
                } elseif ($now < ($s['retry'] ?? 0)) {
                    return;
                }
                $this->enqueue($batch, $this->renderOutput($r, $clear, $value, true), true, $key, $route);
            }
            unset($s['sent'], $s['retry'], $s['empty']);
            return;
        }
        $escalate = $empty && empty($s['empty']);
        if ($now < ($s['retry'] ?? 0) || (!$escalate && !empty($s['sent']))) {
            return;
        }
        if ($empty) {
            $r['Priority'] = 'Alarm';
        }
        $this->enqueue($batch, $this->renderOutput($r, $r['Body'], $value, false), false, $key, $route);
        $s['empty'] = $empty;
        $s['sent'] = true;
        unset($s['retry'], $s['rejected']);
    }

    private function deviceLabel(int $id): string
    {
        $parts = array_values(array_filter(array_map('trim', explode('\\', IPS_GetLocation($id))), 'strlen'));
        $leaf = array_pop($parts);
        if (preg_match('/^(?:low[_-]?bat(?:tery)?|battery[_-]?low)$/i', IPS_GetObject($id)['ObjectIdent'] ?? '')) {
            $leaf = 'Batterie';
        }
        $parent = array_pop($parts);
        if (!$parent) {
            return $leaf ?: IPS_GetName($id);
        }
        $generic = '/^(status|state|kontakt|zustand|batterie|battery|lowbat|akku|batteriestand|batteriespannung|spannung|feuchtigkeit|wasser|alarm|schalter|wert|leistung|wirkleistung|power|programmstatus|fertig|läuft|running|finished)$/iu';
        $device = $parent;
        if (preg_match('/^(Fenster|Türen|Wassersensoren)$/iu', $parent) && !preg_match($generic, $leaf)) {
            $device = ['Fenster'=>'Fenster ', 'Türen'=>'Tür ', 'Wassersensoren'=>'Wassersensor '][$parent] ?? '';
            $device .= $leaf;
        } elseif (!$parts && !preg_match($generic, $leaf)) {
            $device = $leaf;
            $parts[] = $parent;
        } elseif (preg_match('/^(status|kanal\s*\d+|channel\s*\d+|batterie|messwerte)$/iu', $parent) && $parts) {
            $device = array_pop($parts);
        } elseif (!preg_match($generic, $leaf) && preg_match('/^(batterie|akku|status|spannung)\s+(.+)$/iu', $leaf, $match)
            && !str_contains($leaf, $parent)) {
            $device = $match[2];
            $parts[] = $parent;
        }
        $device = preg_replace('/^Fensterschalter\s+/iu', 'Fenster ', $device);
        if (preg_match('/:\d+$/', $device) && preg_match('/homematic/i', implode(' ', $parts))) {
            return preg_replace('/:\d+$/', '', $device);
        }
        $place = array_reverse(array_slice($parts, -2));
        foreach ($place as $part) {
            if (!str_contains($device, $part)) {
                $device .= ' · ' . $part;
            }
        }
        return $device;
    }

    private function reading(array $r, mixed $value, array $labels): string
    {
        $raw = is_bool($value) ? (string) (int) $value : (string) $value;
        $mode = $r['BatteryMode'];
        if (str_starts_with($mode, 'Matter')) {
            return ($value / 2) . ' %';
        }
        if (isset($labels[$raw])) {
            return $labels[$raw];
        }
        if ($mode === 'Prozent' || str_starts_with($mode, 'Volt')) {
            return $raw . ($mode === 'Prozent' ? ' %' : ' V');
        }
        if (function_exists('FormatValue')) {
            $formatted = trim(FormatValue((int) $r['Source'], $value));
            if ($formatted !== '' && (!is_bool($value) || !is_numeric($formatted))) {
                return $formatted;
            }
        }
        return is_bool($value) ? ($value ? 'Ein' : 'Aus') : $raw;
    }

    private function validProgress(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && $value >= 0 && $value <= 100;
    }

    private function cyclePhase(array $rule, mixed $value): string
    {
        $timing = $rule['Timing'];
        if ($this->matches($rule, $value)) {
            if (!empty($timing['ready'])) {
                return 'finished';
            }
            return !empty($timing['belowSince']) && !empty($timing['armed']) ? 'pending' : 'idle';
        }
        return $this->runningState($rule, $value) ? 'running' : 'idle';
    }

    private function cycleStatus(array $rule, mixed $value): array
    {
        $timing = $rule['Timing'];
        $device = trim($rule['DeviceLabel'] ?? '') ?: explode(' · ', $this->deviceLabel((int) $rule['Source']))[0];
        $phase = $this->cyclePhase($rule, $value);
        if ($rule['Op'] === '100 %' && $value == 0 && !empty($timing['ready'])) {
            $phase = 'finished';
        }
        // Reset only the tile display, keeping delivery history intact.
        if ($phase === 'idle' || ($phase === 'finished' && ($timing['ended'] ?? 0) < strtotime('today'))) {
            return ['device'=>$device, 'phase'=>'idle', 'status'=>'Nicht in Betrieb'];
        }
        [$times] = $this->finishTimes($rule);
        $status = match ($phase) {
            'finished' => 'fertig' . ($times['{endzeit}'] === '–' ? '' : ' um ' . $times['{endzeit}'] . ' Uhr'),
            'pending' => '· Ende wird geprüft',
            default => 'läuft'
        };
        if ($phase === 'running' && isset($timing['started'])) {
            $minutes = intdiv(max(0, time() - $timing['started']), 60);
            $status .= match ($minutes) {
                0 => ' seit weniger als einer Minute',
                1 => ' seit einer Minute',
                default => ' seit ' . $minutes . ' Minuten'
            };
        }
        return ['device'=>$device, 'phase'=>$phase, 'status'=>$status,
            ...($rule['Op'] === '100 %' ? ['progress'=>$value] : []),
            'start'=>$times['{startzeit}'], 'end'=>$times['{endzeit}'], 'duration'=>$times['{laufzeit}']];
    }

    private function finishTiming(array $r): array
    {
        $state = $r['Timing'] ?? null;
        if ($state === null) {
            $history = json_decode($this->ReadAttributeString('History'), true) ?: [];
            foreach ($this->rules() as $saved) {
                if ($saved['Finish'] && (int) $saved['Source'] === (int) $r['Source']
                    && $saved['Op'] === $r['Op'] && $saved['Limit'] === $r['Limit']) {
                    $state = $history[$this->keyFor($saved)] ?? [];
                    break;
                }
            }
        }
        return $state ?? [];
    }

    private function finishTimes(array $r): array
    {
        $state = $this->finishTiming($r);
        $start = $state['started'] ?? null;
        $end = $state['ended'] ?? null;
        $seconds = $start ? max(0, ($end ?? $state['belowSince'] ?? time()) - $start) : null;
        $spoken = [];
        if ($seconds !== null) {
            $hours = intdiv($seconds, 3600);
            $minutes = intdiv($seconds % 3600, 60);
            if ($hours) {
                $spoken[] = $hours === 1 ? 'eine Stunde' : $hours . ' Stunden';
            }
            if ($minutes) {
                $spoken[] = $minutes === 1 ? 'eine Minute' : $minutes . ' Minuten';
            }
            if (!$spoken) {
                $spoken[] = $seconds === 1 ? 'eine Sekunde' : $seconds . ' Sekunden';
            }
        }
        return [[
            '{startzeit}'=>$start ? date('H:i', $start) : '–',
            '{endzeit}'=>$end ? date('H:i', $end) : '–',
            '{laufzeit}'=>$seconds === null ? '–' : sprintf('%d:%02d:%02d', $hours, $minutes, $seconds % 60)
        ], implode(' und ', $spoken)];
    }

    private function waterType(array $rule): string
    {
        if ($rule['GroupName'] === 'Warnmeldungen') {
            return in_array($rule['SensorKind'] ?? '', ['Wasser','Feuchtigkeit'], true) ? $rule['SensorKind'] : '';
        }
        if (in_array($rule['GroupName'], ['Wassersensoren','Feuchtigkeit'], true)
            || in_array($rule['Title'], ['Wasser erkannt','Feuchtigkeit erkannt'], true)) {
            return $rule['Title'] === 'Feuchtigkeit erkannt' || $rule['GroupName'] === 'Feuchtigkeit' ? 'Feuchtigkeit' : 'Wasser';
        }
        return '';
    }

    private function contactNoun(string $group, int $id, string $label): string
    {
        $path = $label . ' ' . IPS_GetLocation($id);
        if (preg_match('/fenster|window/iu', $path)) {
            return 'Fenster';
        }
        if (preg_match('/tür|tuer|door/iu', $path)) {
            return 'Tür';
        }
        foreach ($this->searchNames() as $pattern => $category) {
            if (in_array($category, ['Fenster','Tür'], true) && preg_match($pattern, $path)) {
                return $category;
            }
        }
        return match ($group) {
            'Fenster'=>'Fenster', 'Türen'=>'Tür', default=>'Kontakt'
        };
    }

    private function spokenReading(string $reading): string
    {
        if (!preg_match('/^([+-]?[\d.,]+)\s*(.*?)$/u', trim($reading), $match)) {
            return $reading;
        }
        $units = [
            'W'=>'Watt', 'kW'=>'Kilowatt', 'MW'=>'Megawatt', 'Wh'=>'Wattstunden',
            'kWh'=>'Kilowattstunden', 'V'=>'Volt', 'mV'=>'Millivolt', 'A'=>'Ampere',
            'mA'=>'Milliampere', '°C'=>'Grad', '°'=>'Grad', '°F'=>'Grad Fahrenheit',
            '%'=>'Prozent', 'lx'=>'Lux', 'km/h'=>'Kilometer pro Stunde', 'm/s'=>'Meter pro Sekunde',
            'm³'=>'Kubikmeter', 'l'=>'Liter', 'L'=>'Liter', 'hPa'=>'Hektopascal', 'Hz'=>'Hertz'
        ];
        $number = preg_replace('/^([+-]?\d+)\.(\d+)$/', '$1,$2', $match[1]);
        return trim($number . ' ' . ($units[$match[2]] ?? $match[2]));
    }

    private function measurementSpeech(string $label, string $reading, bool $interval): string
    {
        $value = $this->spokenReading($reading);
        $article = match (true) {
            preg_match('/(leistung|temperatur|spannung|feuchte|feuchtigkeit|helligkeit|geschwindigkeit|frequenz|energie|stärke)$/iu', $label) === 1 => 'Die',
            preg_match('/(verbrauch|strom|druck|stand|ertrag|bedarf)$/iu', $label) === 1 => 'Der',
            default => ''
        };
        if ($article === '') {
            return $label . ($interval ? ' aktuell ' : ' beträgt ') . $value . '.';
        }
        return $article . ' ' . ($interval ? 'aktuelle ' : '') . $label . ' beträgt ' . $value . '.';
    }

    private function batterySpeech(string $label, string $state): string
    {
        $owner = match (true) {
            preg_match('/(station|tür|türe|pumpe|maschine|kamera|lampe)$/iu', $label) === 1 => 'der ' . $label,
            preg_match('/^(fenster|thermostat|sensor|melder|türkontakt|fensterkontakt)(\s|$)/iu', $label) === 1 => 'am ' . $label,
            default => 'von ' . $label
        };
        $subject = 'Die Batterie ' . $owner;
        return match ($state) {
            'Batterie wechseln' => $subject . ' muss gewechselt werden.',
            'Batterie leer' => $subject . ' ist leer. Bitte jetzt wechseln.',
            'Batterie in Ordnung' => $subject . ' ist in Ordnung.',
            default => 'Der Batteriewert von ' . $label . ' ist ungültig.'
        };
    }

    private function automaticTexts(array $r, mixed $value, string $device, string $reading, array $labels): array
    {
        $id = (int) $r['Source'];
        $path = explode('\\', IPS_GetLocation($id));
        array_pop($path);
        $short = explode(' · ', $device)[0];
        $label = trim($r['DeviceLabel'] ?? '') ?: preg_replace('/:\d+$/', '', $short);
        if ($path && (end($path) === $short || str_starts_with(end($path), 'Fensterschalter '))) {
            array_pop($path);
        }
        if ($path && preg_match('/^(Fenster|Türen|Wassersensoren)$/iu', end($path))) {
            array_pop($path);
        }
        $floor = $room = '';
        foreach ($path as $part) {
            if (preg_match('/^(erdgeschoss|obergeschoss|dachgeschoss|untergeschoss|[eodu]g|keller)$/iu', $part)) {
                $floor = $part;
            } elseif (!preg_match('/homematic|automationen|^kanal|^status$/iu', $part)) {
                $room = $part;
            }
        }
        if (!$room && preg_match('/^keller$/i', $floor)) {
            $room = $floor;
        }
        $unit = preg_match('/^[+-]?[\d.,]+\s*([^\d.,\s].*)$/u', $reading, $m) ? $m[1] : '';
        if ($unit === '' && is_numeric($value) && !$labels) {
            $variable = IPS_GetVariable($id);
            $presentation = ($variable['VariableCustomPresentation'] ?? []) ?: ($variable['VariablePresentation'] ?? []);
            $unit = trim($presentation['SUFFIX'] ?? '');
            if ($unit !== '' && is_numeric($reading)) {
                $reading .= ' ' . $unit;
            }
        }
        $group = $r['GroupName'];
        if (trim($r['DeviceLabel'] ?? '') === '') {
            $label = preg_replace('/^Schalter\s+(?=.*(?:tür|tuer|fenster))/iu', '', $label);
        }
        $active = $this->condition($r, $value);
        $state = $reading;
        $message = $compact = $speech = $reset = '';
        $times = [];
        if ($r['Finish']) {
            $r['Timing'] = $this->finishTiming($r);
            $phase = $this->cyclePhase($r, $value);
            [$times, $duration] = $this->finishTimes($r);
            if ($r['Op'] === '100 %') {
                $times['{fortschritt}'] = $this->validProgress($value) ? str_replace('.', ',', (string) $value) . ' %' : '–';
            }
            $article = match (true) {
                preg_match('/^(waschmaschine|spülmaschine|ladestation)/iu', $label) === 1 => 'Die ',
                preg_match('/^ladegerät/iu', $label) === 1 => 'Das ',
                preg_match('/^(tumbler|.*trockner|geschirrspüler|backofen|3d[ -]?drucker)/iu', $label) === 1 => 'Der ',
                default => ''
            };
            [$state, $compact, $speech] = match ($phase) {
                'running' => ['läuft', $label . ' läuft', $article . $label . ' läuft.'],
                'pending' => ['Ende wird geprüft', $label . ' · Ende wird geprüft', $label . '. Das Programmende wird geprüft.'],
                'finished' => ['Fertig', $label . ' fertig', $article . $label . ' ist fertig.'],
                default => ['nicht in Betrieb', $label . ' nicht in Betrieb', $article . $label . ' ist nicht in Betrieb.']
            };
            $message = $compact;
            $reset = $phase === 'running' ? $label . ' läuft wieder.' : $compact;
            if ($phase === 'finished') {
                if ($duration !== '') {
                    $message .= "\n" . $times['{startzeit}'] . '–' . $times['{endzeit}'] . ' Uhr · Laufzeit ' . $times['{laufzeit}'];
                    $speech .= ' Das Programm hat ' . $duration . ' gedauert.';
                } elseif ($times['{endzeit}'] !== '–') {
                    $message .= ' um ' . $times['{endzeit}'] . ' Uhr';
                }
            }
        } elseif ($r['BatteryMode'] !== 'Manuell' || $group === 'Batterien' || $r['Title'] === 'Batterie') {
            $state = match (true) {
                $active === null => 'Messwert ungültig',
                $active[1] => 'Batterie leer',
                $active[0] => 'Batterie wechseln',
                default => 'Batterie in Ordnung'
            };
            $compact = $label . ' · ' . $state;
            $message = is_bool($value) ? $compact : $compact . ' (' . $reading . ')';
            $speech = $this->batterySpeech($label, $state);
            $reset = $label . ' · Batterie wieder in Ordnung';
        } elseif (in_array($group, self::CONTACT_GROUPS, true)) {
            $noun = $this->contactNoun($group, $id, $label);
            $state = match (true) {
                preg_match('/^(offen|geöffnet|open|opened)$/iu', $reading) === 1 => 'geöffnet',
                preg_match('/^(geschlossen|zu|closed|shut)$/iu', $reading) === 1 => 'geschlossen',
                preg_match('/^(gekippt|tilted)$/iu', $reading) === 1 => 'gekippt',
                !$labels && is_bool($value) => $value ? 'geöffnet' : 'geschlossen',
                default => $reading
            };
            $place = trim(preg_replace('/^(fenster|tür)(kontakt)?\s*/iu', '', $label)) ?: $room;
            $where = preg_match('/^(ankleide|küche|garage|werkstatt|waschküche|diele)$/iu', $place) ? ' in der ' : ' im ';
            $subject = preg_match('/^(fenster|tür)(kontakt)?(\s|$)/iu', $label)
                ? ($noun === 'Fenster' ? 'Das Fenster' : 'Die Tür') . ($place ? $where . $place : '') : $label;
            $message = $compact = ($label === $noun && $room ? $label . ' ' . $room : $label) . ' ' . $state;
            if (preg_match('/^\S+türe?$/iu', $label)) {
                $subject = 'Die ' . $label;
            }
            $speech = $subject . (in_array($state, ['geöffnet','geschlossen','gekippt'], true) ? ' wurde ' : ' meldet ') . $state . '.';
            $reset = $speech;
        } elseif (($water = $this->waterType($r)) !== '') {
            $state = $active[0] ? $water . ' erkannt' : 'trocken';
            $reset = $label . ' ist wieder trocken.';
            $message = $active[0] ? $label . ' hat ' . $state : $reset;
            $place = preg_replace('/^(?:Wasser|Feuchtigkeits)sensor\s+/iu', '', $label);
            $compact = $place . ' · ' . $state;
            $speech = $active[0] ? 'Achtung! ' . $message . '.' : $reset;
            if ($active[0] && $place !== $label && $place === $room) {
                $where = preg_match('/^(küche|garage|waschküche|werkstatt|ankleide)$/iu', $room) ? 'In der ' : 'Im ';
                $speech = 'Achtung! ' . $where . $room . ' wurde ' . $state . '.';
            }
            if ($active[0] && $room && preg_match('/^Wassersensor (Waschmaschine|Spülmaschine|Wärmepumpe)$/iu', $label, $match)) {
                $where = preg_match('/^(küche|garage|waschküche)$/iu', $room) ? 'In der ' : 'Im ';
                $speech = 'Achtung! ' . $where . $room . ' wurde bei der ' . $match[1] . ' ' . $state . '.';
            }
        }
        $measurement = (is_int($value) || is_float($value)) && !$labels;
        if ($message === '' && $group === 'Warnmeldungen' && !$measurement && !in_array($state, ['Ein','Aus'], true)) {
            $alarm = preg_match('/^(alarm|warnung|störung|fehler)$/iu', trim($state));
            $subject = preg_match('/(pumpe|anlage|maschine|station)$/iu', $label) ? 'Die ' . $label : $label;
            $report = match (strtolower(trim($state))) {
                'alarm'=>'einen Alarm', 'warnung'=>'eine Warnung', 'fehler'=>'einen Fehler',
                'störung'=>'eine Störung', 'ok'=>'keine Störung', default=>$state
            };
            $message = $label . ' meldet ' . $state;
            $compact = $label . ' · ' . $state;
            $speech = ($alarm ? 'Achtung! ' : '') . $subject . ' meldet ' . $report . '.';
        }
        if ($message === '' && in_array($group, ['Schalter','Licht und Relais','Warnmeldungen'], true) && in_array($state, ['Ein','Aus'], true)) {
            $state = $state === 'Ein' ? 'eingeschaltet' : 'ausgeschaltet';
            $message = $compact = $label . ' ' . $state;
            $subject = preg_match('/licht$/iu', $label) ? 'Das ' . $label : $label;
            $speech = $subject . ' wurde ' . $state . '.';
        }
        $interval = $r['Op'] === 'Intervall';
        if ($interval || ($message === '' && ($group !== '' || $unit !== ''))) {
            $state = $reading;
            $message = $compact = $label . ' · ' . $reading;
            $speech = preg_match('/^[+-]?\d/u', $reading) && !$labels
                ? $this->measurementSpeech($label, $reading, $interval)
                : $label . ' meldet ' . $reading . '.';
        }
        $message = $message ?: $label . ' meldet ' . $state;
        return $times + [
            '{gerät}'=>$label, '{standort}'=>$device, '{raum}'=>$room, '{etage}'=>$floor,
            '{zustand}'=>$state, '{messwert}'=>$reading, '{einheit}'=>$unit, '{datum}'=>date('d.m.Y'),
            '{meldung}'=>$message, '{entwarnung}'=>$reset ?: $message,
            '{kurztext}'=>$compact ?: $label . ' · ' . $state, '{ansage}'=>$speech ?: $message . '.'
        ];
    }

    private function message(array $r, mixed $value, string $body, bool $clear = false, ?array &$tokens = null): array
    {
        $id = (int) $r['Source'];
        $raw = is_bool($value) ? (string) (int) $value : (string) $value;
        $labels = $this->labelsFor(IPS_GetVariable($id), $value);
        $reading = $this->reading($r, $value, $labels);
        $device = $this->deviceLabel($id);
        $mode = $r['BatteryMode'];
        $manualValue = str_starts_with($mode, 'Matter') ? (string) ($value / 2) : ($labels[$raw] ?? (is_bool($value) ? ($value ? 'Ein' : 'Aus') : $raw));
        $vars = ['{name}'=>IPS_GetName($id), '{anzeige}'=>$reading,
            '{wert}'=>$manualValue, '{roh}'=>$raw, '{zeit}'=>date('H:i')];
        $vars += $this->automaticTexts($r, $value, $device, $reading, $labels);
        if (trim($r['DeviceLabel'] ?? '') !== '') {
            $device = $vars['{gerät}'];
        }
        $tokens = $vars;
        $title = strtr($r['Title'], $vars);
        $text = strtr($body, $vars);
        if ($clear) {
            return [$title, $text, $device, $reading];
        }
        $defaults = ['{name} meldet {wert}', '{name} – {wert}', ...self::OLD_BATTERY_TEXTS];
        $group = $r['GroupName'];
        $heading = $title;
        $detail = $reading;
        if (!empty($r['Problem'])) {
            return [$r['Problem'], $device, $device, $r['Problem']];
        }
        $condition = $this->condition($r, $value);
        if ($r['Finish']) {
            if ($title === 'Symcon' || in_array($title, ['Schalter','Gerät','Einstellung','Licht / Relais','Kontakt'], true)) {
                $title = ($r['Test'] ?? false) || $vars['{zustand}'] !== 'Fertig' ? 'Fertigmelder' : 'Fertig';
            }
            if (in_array($body, $defaults, true)) {
                $text = $vars['{meldung}'];
            }
            return [$title, $text, $device, $reading];
        }
        $isBattery = $mode !== 'Manuell' || $group === 'Batterien' || $title === 'Batterie';
        if ($isBattery) {
            $heading = $condition === null ? 'Batteriewert ungültig' : $vars['{zustand}'];
            $detail = is_bool($value) ? '' : (str_starts_with($mode, 'Volt') ? 'Spannung' : 'Batteriestand') . ' · ' . $reading;
        } elseif (($water = $this->waterType($r)) !== '') {
            $heading = $condition[0] ? $water . ' erkannt' : ($water === 'Wasser' ? 'Kein Wasser erkannt' : 'Keine Feuchtigkeit');
            $detail = isset($labels[$raw]) ? $reading : '';
            $reading = $heading;
        } elseif (in_array($group, self::CONTACT_GROUPS, true)) {
            $heading = $this->contactNoun($group, $id, $vars['{gerät}']) . ' ' . $vars['{zustand}'];
            $detail = '';
        } elseif ($title === 'Symcon') {
            $heading = match (true) {
                $r['Op'] === 'Intervall' => $vars['{gerät}'],
                $group === 'Warnmeldungen' => $vars['{gerät}'],
                $group !== '' => $group,
                default => IPS_GetName($id)
            };
        }
        if (in_array($title, ['Symcon','Batterie','Wasser erkannt','Feuchtigkeit erkannt','Kontakt'], true)) {
            $title = $heading;
        }
        if (in_array($body, $defaults, true) || ($isBattery && $body === '{meldung}' && $title === $heading)) {
            $text = $vars['{meldung}'];
            if ($isBattery) {
                $text = $vars['{gerät}'];
                foreach (array_unique([$vars['{raum}'], $vars['{etage}']]) as $place) {
                    if ($place !== '' && !str_contains($text, $place) && !str_contains($place, $vars['{gerät}'])) {
                        $text .= ' · ' . $place;
                    }
                }
                $text .= $detail !== '' ? "\n" . $detail : '';
            }
        } elseif (($condition[1] ?? false) && !str_contains($text, 'Batterie leer')) {
            $text = 'Batterie leer – ' . $text;
        }
        return [$title, $text, $device, $reading];
    }

    private function renderOutput(array $r, string $body, mixed $value, bool $clear): array
    {
        [$title, $text] = $this->message($r, $value, $body, $clear, $tokens);
        $prefix = $clear ? 'Entwarnung' : (($r['Test'] ?? false) ? 'TEST' : $r['Priority']);
        if ($r['Target'] === self::PUSHOVER) {
            $tokens['{titel}'] = $title;
            $tokens['{nachricht}'] = $text;
            $subject = trim(strtr($r['PushoverTitle'], $tokens)) ?: $title;
            $subject = ($clear ? 'Entwarnung – ' : (!empty($r['Test']) ? 'TEST – ' : '')) . $subject;
            $message = !empty($r['Problem']) ? $text : strtr($clear ? $body : $r['PushoverText'], $tokens);
            return [$title, $text, $this->shorten($subject, 250), $this->shorten(trim($message), 1024), $tokens];
        }
        if ($r['Target'] === self::SMS) {
            $tokens['{titel}'] = $title;
            $tokens['{nachricht}'] = $text;
            $sms = !empty($r['Problem']) ? $title . ' ' . $text : strtr($clear ? $body : $r['SMSText'], $tokens);
            if (!$clear && empty($r['Problem']) && $r['SMSText'] === '{kurztext}') {
                if ($r['Finish'] && ($tokens['{endzeit}'] ?? '–') !== '–' && $tokens['{zustand}'] === 'Fertig') {
                    $sms .= ' um ' . $tokens['{endzeit}'] . ' Uhr';
                } elseif ($r['GroupName'] === 'Batterien' && !is_bool($value) && preg_match('/[%V]$/', $tokens['{messwert}'])) {
                    $sms .= ' (' . $tokens['{messwert}'] . ')';
                }
            }
            $sms = trim($sms);
            $sms = strtr($sms, [
                'ä'=>'ae','ö'=>'oe','ü'=>'ue','Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue','ß'=>'ss','ẞ'=>'SS',
                "a\u{0308}"=>'ae',"o\u{0308}"=>'oe',"u\u{0308}"=>'ue',
                "A\u{0308}"=>'Ae',"O\u{0308}"=>'Oe',"U\u{0308}"=>'Ue'
            ]);
            if ($sms !== '' && !empty($r['Test'])) {
                $sms = 'TEST ' . $sms;
            }
            return [$title, $text, $title, $this->shorten($sms, 160), $tokens];
        }
        if ($r['Target'] === self::MAIL) {
            $tokens['{titel}'] = $title;
            $tokens['{nachricht}'] = $text;
            $subject = trim(preg_replace('/[\r\n]+/', ' ', strtr($r['MailSubject'], $tokens)));
            $subject = ($clear ? 'Entwarnung – ' : (!empty($r['Test']) ? 'TEST – ' : '')) . $subject;
            $mail = $clear || !empty($r['Problem']) ? $text : strtr($r['MailText'], $tokens);
            if (!$clear && empty($r['Problem']) && $r['MailText'] === '{meldung}') {
                $place = array_unique(array_filter([$tokens['{raum}'], $tokens['{etage}']]));
                $mail .= "\n\n" . ($place ? 'Standort · ' . implode(' · ', $place) . "\n" : '')
                    . 'Zeitpunkt · ' . $tokens['{datum}'] . ' um ' . $tokens['{zeit}'] . ' Uhr';
            }
            return [$title, $text, $subject, $mail, $tokens];
        }
        if ($r['Target'] >= 0 && !$clear && $value === true && $body === '{meldung}'
            && empty($r['Problem']) && $r['GroupName'] === 'Warnmeldungen'
            && preg_match('/taster\b/iu', $tokens['{gerät}']) && $text === $tokens['{gerät}'] . ' eingeschaltet') {
            $text = $tokens['{gerät}'] . ' betätigt.';
        }
        $text = $this->shorten($text, 256);
        $message = '';
        if ($r['Target'] < 0) {
            $template = $clear ? $body : trim($r[$r['Target'] === self::SPEECH ? 'SpeechText' : 'DisplayText']);
            $fallback = $r['Target'] === self::SPEECH ? '{ansage}' : '{kurztext}';
            $tokens['{titel}'] = $title;
            $tokens['{nachricht}'] = $text;
            $message = trim(preg_replace('/\s+/u', ' ', strtr($template === '' ? $fallback : $template, $tokens)));
            if (!empty($r['Problem'])) {
                $message = trim($title . '. ' . $text);
            }
        }
        return [$title, $text, $this->pushTitle($prefix, $title), $message, $tokens];
    }

    // Queue access shares the evaluation lock. Only the worker lock spans network I/O.
    private function enqueue(?array &$batch, array $output, bool $clear, string $key, string $route): void
    {
        // Read and write the persistent queue only once per event, even with many recipients.
        if ($batch === null) {
            $jobs = json_decode($this->ReadAttributeString('Outbox'), true, 512, JSON_THROW_ON_ERROR);
            $batch = ['jobs'=>$jobs, 'original'=>count($jobs)];
        }
        if (count($batch['jobs']) >= 1000) {
            throw new RuntimeException('Versandwarteschlange voll (1000 Aufträge).');
        }
        $batch['jobs'][] = [
            'key'=>$key, 'route'=>$route, 'clear'=>$clear,
            'output'=>array_slice($output, 0, 4)
        ];
    }

    public function DeliverNext(): void
    {
        $worker = 'InfoCenter.Delivery.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($worker, 1)) {
            return;
        }
        try {
            $this->processDelivery();
        } finally {
            IPS_SemaphoreLeave($worker);
        }
    }

    private function processDelivery(): void
    {
        $lock = 'InfoCenter.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            return;
        }
        try {
            $jobs = json_decode($this->ReadAttributeString('Outbox'), true, 512, JSON_THROW_ON_ERROR);
            $job = array_shift($jobs);
            if (!$job) {
                $this->SetTimerInterval('Delivery', 0);
                return;
            }
            // Claim before sending, especially for paid SMS. Never replay an uncertain delivery after restart.
            $this->WriteAttributeString('Outbox', json_encode($jobs, JSON_THROW_ON_ERROR));
            $this->SetTimerInterval('Delivery', $jobs ? 1000 : 0);
        } finally {
            IPS_SemaphoreLeave($lock);
        }

        try {
            // Resolve only an unchanged, enabled destination. No credentials are stored in the queue.
            foreach ($this->rules() as $index => $r) {
                if (!$r['AutoPush'] || $this->routeHash($r) !== $job['route']) {
                    continue;
                }
                if ($r['UseGate'] && !$this->gateOpen($r)) {
                    return;
                }
                try {
                    $this->deliverOutput($r, $job['output'], $job['clear']);
                } catch (Throwable $e) {
                    $permanent = $r['Target'] === self::PUSHOVER && $e instanceof DomainException;
                    $this->deliveryFailed($job, $r, $permanent);
                    $this->LogMessage('Zeile ' . ($index + 1) . ' / ' . $this->destinationName($r['Target'], $r['MailID'], $r['PushoverKey'] ?? $r['SMSKey']) . ' – ' . $e->getMessage(), KL_ERROR);
                }
                return;
            }
        } finally {
            if ($jobs) {
                $this->SetTimerInterval('Delivery', 100);
            }
        }
    }

    private function routeHash(array $rule): string
    {
        unset($rule['PushoverSelection']);
        if ($rule['Target'] === self::PUSHOVER) {
            // Cancel pending messages when the account or recipient changes.
            $rule['PushoverUser'] = $this->pushoverRecipients()[$rule['PushoverKey']]['user'] ?? '';
            unset($rule['PushoverKey']);
            $rule['PushoverToken'] = trim($this->ReadPropertyString('PushoverToken'));
        } else {
            // Preserve queued deliveries from versions without Pushover.
            unset($rule['ToPushover']);
            foreach (self::PUSHOVER_FIELDS as $field) {
                unset($rule[$field]);
            }
        }
        return hash('sha256', json_encode($rule, JSON_THROW_ON_ERROR));
    }

    private function deliveryFailed(array $job, array $rule, bool $permanent): void
    {
        $lock = 'InfoCenter.' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            return;
        }
        try {
            $jobs = json_decode($this->ReadAttributeString('Outbox'), true, 512, JSON_THROW_ON_ERROR);
            $key = $job['key'];
            foreach ($jobs as $i => $next) {
                if ($next['key'] === $key) {
                    // A later transition takes precedence. Do not clear an undelivered alarm.
                    if (!$job['clear'] && $next['clear']) {
                        unset($jobs[$i]);
                        $this->WriteAttributeString('Outbox', json_encode(array_values($jobs), JSON_THROW_ON_ERROR));
                    }
                    return;
                }
            }
            $history = json_decode($this->ReadAttributeString('History'), true, 512, JSON_THROW_ON_ERROR);
            if (!isset($history[$key])) {
                return;
            }
            $state = &$history[$key];
            if ($permanent) {
                // A rejected request must not be repeated or followed by an all-clear.
                if (!$job['clear'] && !empty($state['sent'])) {
                    $state['rejected'] = true;
                    $this->WriteAttributeString('History', json_encode($history, JSON_THROW_ON_ERROR));
                }
                return;
            }
            if ($rule['Op'] === 'Intervall') {
                if (!isset($state['next'])) {
                    return;
                }
                $state['next'] = time();
            } elseif ($job['clear']) {
                if ($rule['Finish'] || !empty($state['sent'])) {
                    return;
                }
                $state['sent'] = true;
            } elseif (!empty($state['sent'])) {
                unset($state['sent'], $state['empty']);
            } else {
                return;
            }
            $state['retry'] = time() + 300;
            $this->WriteAttributeString('History', json_encode($history, JSON_THROW_ON_ERROR));
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function deliverOutput(array $r, array $output, bool $clear): void
    {
        [, $text, $pushTitle, $message] = $output;
        if ($r['Target'] === self::PUSHOVER) {
            $this->sendPushover($r, $pushTitle, $message, $clear);
        } elseif ($r['Target'] === self::SMS) {
            $this->sendSMS($r, $message);
        } elseif ($r['Target'] === self::MAIL) {
            $error = $this->mailError($r);
            if ($error !== '') {
                throw new RuntimeException($error);
            }
            if (!SMTP_SendMail((int) $r['MailID'], $pushTitle, $message)) {
                throw new RuntimeException('SMTP-Versand fehlgeschlagen.');
            }
        } elseif ($r['Target'] < 0) {
            if ($clear && $r['Target'] === self::DISPLAY) {
                $r['DisplaySound'] = '';
            }
            $partial = $this->deliverExternal($r['Target'], $message, [], $r);
            if ($partial !== '') {
                if (!empty($r['Test'])) {
                    throw new RuntimeException($partial);
                }
                // Retrying the whole group would repeat successful announcements.
                $this->LogMessage($partial, KL_WARNING);
            }
        } else {
            $this->dispatch($r['Target'], $pushTitle, $text, $r['Sound']);
        }
    }

    private function pushTitle(string $priority, string $title): string
    {
        // Symcon checks the complete UTF-8 payload, including the separator.
        $prefix = $priority . ' – ';
        $full = $prefix . $title;
        if (strlen($full) <= 32) {
            return $full;
        }
        if (preg_match('/^.*?taster\s+(?:am|an der|im)\s+(.+)$/iu', $title, $match)
            && strlen($prefix . $match[1]) <= 32) {
            return $prefix . $match[1];
        }

        // Keep complete graphemes, including combining marks and joined emoji.
        $short = '';
        preg_match_all('/\X/u', $full, $clusters);
        foreach ($clusters[0] as $cluster) {
            if (strlen($short) + strlen($cluster) + strlen('…') > 32) {
                break;
            }
            $short .= $cluster;
        }
        if ($short === $prefix) {
            return $prefix . '…';
        }
        $words = preg_replace('/\s+\S*$/u', '', $short);
        if (strlen($words) > strlen($prefix) && !preg_match('/^\s/u', substr($full, strlen($short)))) {
            $short = $words;
        }
        return rtrim($short) . '…';
    }

    private function dispatch(int $target, string $title, string $text, string $sound): void
    {
        $ok = match ($this->channel($target)) {
            'VISU' => VISU_PostNotificationEx($target, $title, $text, '', $sound, 0),
            'WFC' => WFC_PushNotification($target, $title, $text, $sound, 0),
            default => false
        };
        if ($ok === false || $ok === 0) {
            throw new RuntimeException('Versand fehlgeschlagen.');
        }
    }

    private function shorten(string $text, int $limit): string
    {
        preg_match('/^.{0,' . $limit . '}/us', $text, $match);
        return $match[0] ?? '';
    }
}
