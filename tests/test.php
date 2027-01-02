<?php
// Offline-Test. Die Symcon- und Versandfunktionen sind vollständig simuliert.
const INSTANCE_VISUALIZATION_TYPE_HTML=1;
const VM_UPDATE = 1, KL_ERROR = 2;
class IPSModuleStrict {
    public int $InstanceID = 10;
    public array $rules = [], $watch = [];
    public array $fields = [];
    public string $names='{}';
    public array $tile=[], $buffers=[];
    function GetBuffer($key){return $this->buffers[$key]??'';}
    function SetBuffer($key,$value){$this->buffers[$key]=$value;}
    public array $visualizationTypes=[];
    public bool $allowFullscreen=true;
    function SetVisualizationType($type) {
        $this->visualizationTypes[]=$type;
        return $type===INSTANCE_VISUALIZATION_TYPE_HTML || $this->allowFullscreen;
    }
    function UpdateVisualizationValue($json) {$this->tile=json_decode($json,true);}
    public string $ignored='{}';
    function UpdateFormField($k,$attr,$json) {if ($attr==='image') $this->fields[$k.'Data']=$json; if ($attr==='options') $this->fields[$k.'Options']=json_decode($json,true); if ($attr==='visible') $this->fields[$k.'Visible']=$json; if ($attr==='visible' && in_array($k,['Priority','Sound','Title','Body','Clear'])) return; $this->fields[$k]=$attr==='values'?json_decode($json,true):$json;}
    public string $history = '{}', $outbox = '[]', $quota = '{}', $voiceQuota = '{}';
    public bool $autoDrain = true, $useMelderOrder = false;
    function ReadPropertyBoolean($k) {return $k==='UseMelderOrder' && $this->useMelderOrder;}
    public int $deliveryTimer = 0;
    public int $status;
    public function ApplyChanges(): void {}
    public array $mailTargets = [];
    public array $targets = [['VisuID'=>2]];
    public array $terms=[];
    function ReadPropertyString($k) {if (str_starts_with($k,'Pushover')) return ''; if ($k==='SMSTargets') return '[]'; if ($k==='MailTargets') return json_encode($this->mailTargets); if (str_ends_with($k,'Names')) return $this->terms[$k] ?? ''; return json_encode($k==='Targets' ? $this->targets : $this->rules);}
    public array $limits=['LowPercent'=>20,'EmptyPercent'=>5];
    public array $volts=[];
    function ReadPropertyFloat($k) {
        if (isset($this->volts[$k])) return $this->volts[$k];
        $cells=(new ReflectionClass(InfoCenter::class))->getConstant('VOLTS');
        foreach ($cells as $cell=>$limits) foreach (['Low','Empty'] as $i=>$suffix)
            if ($k==='Volt'.$cell.$suffix) return $limits[$i];
        throw new Exception($k);
    }
    function ReadPropertyInteger($k) {return $this->limits[$k] ?? 0;}
    function ReadAttributeString($k) {if ($k==='VoiceQuota') return $this->voiceQuota; if ($k==='PushoverQuota') return $this->quota; if ($k==='Outbox') return $this->outbox; if ($k==='SourceNames') return $this->names; return $k==='Ignored' ? $this->ignored : $this->history;}
    function WriteAttributeString($k,$v) {if ($k==='VoiceQuota') {$this->voiceQuota=$v;return;} if ($k==='PushoverQuota') {$this->quota=$v;return;} if ($k==='Outbox') {$this->outbox=$v;return;} if ($k==='SourceNames') $this->names=$v; elseif ($k==='Ignored') $this->ignored=$v; else $this->history=$v;}
    function GetMessageList() {return $this->watch;}
    function GetReferenceList() {return [];}
    function RegisterReference($id) {}
    function RegisterMessage($id,$msg) {$this->watch[$id]=[$msg];}
    function UnregisterMessage($id,$msg) {unset($this->watch[$id]);}
    public array $timerIntervals=[];
    function SetTimerInterval($k,$i) {
        if ($k==='Delivery') {
            $this->deliveryTimer=$i;
            if ($i && $this->autoDrain) $GLOBALS['scheduled']=$this;
        } else $this->timerIntervals[$k]=$i;
    }
    function SetStatus($s) {$this->status=$s;}
    function LogMessage($text,$level) {throw new Exception($text);}
}
$locks=[];
function IPS_SemaphoreEnter($name,$wait) {
    if (isset($GLOBALS['locks'][$name])) return false;
    return $GLOBALS['locks'][$name]=true;
}
function IPS_SemaphoreLeave($name) {
    global $locks,$scheduled,$draining;
    unset($locks[$name]);
    // Run simulated timers only after the event handler releases its lock.
    if (!$locks && empty($draining) && isset($scheduled)) {
        $draining=true;
        try {
            while (isset($scheduled)) {
                $module=$scheduled;
                $scheduled=null;
                $module->DeliverNext();
            }
        } finally { $draining=false; }
    }
}
function IPS_VariableExists($id) {return isset($GLOBALS['samples'][$id]) || in_array($id,[1,4,5]);}
function IPS_GetInstanceListByModuleID($id) {return match($id) {
    '{375EAF21-35EF-4BC4-83B3-C780FD8BD88A}'=>[91,92],
    '{96102E00-FD8C-4DD3-A3C2-376A44895AB1}'=>$GLOBALS['smsInstances'] ?? [93],
    '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}'=>[2],
    '{3565B1F2-8F7B-4311-A4B6-1BF1D868F39E}'=>[3],
    default=>[]
};}
function IPS_InstanceExists($id) {return in_array($id,[2,3,91,92,...($GLOBALS['smsInstances'] ?? [93])]) || isset($GLOBALS['batteryDevices'][$id]);}
function IPS_GetChildrenIDs($id) {return $GLOBALS['batteryDevices'][$id] ?? [];}
function IPS_GetObjectIDByIdent($ident,$parent) {return false;}
function IPS_GetVariable($id) {return $GLOBALS['samples'][$id] ?? ['VariableType'=>$id===4 ? 2 : 0];}
function IPS_GetInstance($id) {return ['ModuleInfo'=>['ModuleID'=>$id]];}
function IPS_GetModule($id) {if (in_array($id,[93,94])) return ['Prefix'=>'SMS']; return ['Prefix'=>in_array($id,[91,92])?'SMTP':($id===2?'VISU':'WFC')];}
function IPS_GetName($id) {return 'Tür';}
function GetValue($id) {return $GLOBALS['values'][$id] ?? null;}
function SMS_Send(...$args) {$GLOBALS['smsOut'][]=$args; return $GLOBALS['smsResult']??'msg-id';}
function SMTP_SendMail(...$args) {$GLOBALS['mailOut'][]=$args; return $GLOBALS['smtpOK']??true;}
function VISU_PostNotificationEx(...$args) {$GLOBALS['out'][]=$args;return 123;}
function WFC_PushNotification(...$args) {$GLOBALS['out'][]=$args;return true;}
function check($ok,$name) {
    if (!$ok) throw new Exception($name);
    echo "OK $name\n";
}
$manifest=json_decode(file_get_contents(__DIR__.'/../InfoCenter/module.json'),true,512,JSON_THROW_ON_ERROR);
check(!array_diff(['id','name','type','vendor','aliases','url','parentRequirements','childRequirements','implemented','prefix'],array_keys($manifest))
    && filter_var($manifest['url'], FILTER_VALIDATE_URL),'Modulbeschreibung und URL');
check($manifest['name']==='InfoCenter' && $manifest['aliases']===[],'Einheitlicher Modulname ohne alten Alias');
require __DIR__.'/../InfoCenter/module.php';
$values=[1=>false,4=>-14.5,5=>false];
$out=[];
$tileTest=new InfoCenter();
$tileTest->ApplyChanges();
check($tileTest->visualizationTypes===[1],'Normale HTML-Kachel ohne Vollbildkonstante vor Symcon 9.1');
define('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN',2);
$tileTest->visualizationTypes=[];
$tileTest->ApplyChanges();
check($tileTest->visualizationTypes===[2],'Maximierbare HTML-Kachel ab Symcon 9.1');
$tileTest->visualizationTypes=[];
$tileTest->allowFullscreen=false;
$tileTest->ApplyChanges();
check($tileTest->visualizationTypes===[2,1],'Normale HTML-Kachel bei abgelehntem Vollbildmodus');
$m=new InfoCenter();
$row=['Enabled'=>true,'Source'=>1,'Clear'=>'Zu','Sound'=>'siren','Priority'=>'Alarm'];
$m->rules=[$row];
$m->ApplyChanges();
$m->Tick();
check(!$out && isset($m->watch[1]),'Überwachung');
$values[1]=true;
$m->MessageSink(0,1,VM_UPDATE,[true,true]);
$m->Tick();
$m->ApplyChanges();
$m->Tick();
check($out===[[2,'Alarm – Tür',"Raum / 1 meldet Ein",'','siren',0]],'Kachel, Ton, Alarm, keine Duplikate');
$values[1]=false;
$m->Tick();
check(count($out)===2 && $out[1][2]==='Zu','Entwarnung');
$m->targets=[['VisuID'=>3]];
$m->rules=[['Enabled'=>true,'Source'=>4,'Op'=>'>','Limit'=>'-15,0','Priority'=>'Warnung','Target'=>2,'Presence'=>5]];
$m->ApplyChanges();
$m->Tick();
check(count($out)===3 && !isset($m->watch[1]) && !isset($m->watch[5]),'Alte Anwesenheitsfilter entfallen');
check($out[2]===[3,'Warnung – Tür',"Raum / 4 meldet -14.5",'bell',0],'WebFront und Grenzwert');
$m->targets=[['VisuID'=>2]];
$m->rules=[['Source'=>1,'Enabled'=>true,'Delay'=>1,'Repeat'=>2,'Cooldown'=>3]];
$m->ApplyChanges();
$values[1]=true;
$m->Tick();
check(count($out)===4,'Sofortige Meldung');
$m->Tick();
check(count($out)===4,'Keine Wiederholung');
$m->rules=[['Source'=>999]+$row];
$m->ApplyChanges();
check($m->status===201,'Ungültige Variable');

$out=[];
$values[1]=true;
$m->rules=[$row + ['Target'=>2]];
$m->ApplyChanges();
$m->Tick();
$m->targets=[['VisuID'=>2],['VisuID'=>3],['VisuID'=>3]];
$m->ApplyChanges();
$m->Tick();
check(array_column($out,0)===[2,3],'Einzelziel bleibt erhalten, neue Visu nur einmal');
$values[1]=false;
$m->Tick();
check(array_column($out,0)===[2,3,2,3],'Entwarnung an beide Ziele');
$values[1]=true;
$m->Tick();
check(array_column($out,0)===[2,3,2,3,2,3],'Alarm an beide Ziele');
$m->targets=[['VisuID'=>3],['VisuID'=>99]];
$m->rules=[array_replace($row,['Title'=>'Neu'])];
$m->ApplyChanges();
$out=[];
$m->Tick();
check(array_column($out,0)===[3] && str_contains($m->CheckRules(),'Visu 99'),'Ungültiges globales Ziel isoliert');

$m->targets=[];
$m->rules=[$row+['Target'=>2]];
$m->ApplyChanges();
$out=[];
$m->Tick();
check(!$out && $m->status===201,'Keine Zustellung an alte Einzelziele');
$m->targets=[['VisuID'=>2],['VisuID'=>3]];
$m->rules=[$row,array_replace($row,['Title'=>'Zweiter Melder'])];
$m->ApplyChanges();
$m->Tick();
check(array_column($out,0)===[2,3,2,3],'Alle Melder nutzen dieselben globalen Ziele');

function IPS_GetVariableList() {return array_keys($GLOBALS['samples']);}
function IPS_GetLocation($id) {return $GLOBALS["fixture"][$id]["ObjectName"] ?? "Raum / $id";}
function IPS_GetObject($id) {return $GLOBALS['fixture'][$id] ?? ['ObjectName'=>$id===106?'Akku':'Gerät','ObjectIdent'=>$id===107?'LOWBAT':''];}
function IPS_VariableProfileExists($key) {return $key==='Program' || isset($GLOBALS['testProfiles'][$key]);}
function IPS_GetVariableProfile($key) {return $GLOBALS['testProfiles'][$key] ?? ['Associations'=>[['Value'=>0,'Name'=>'Bereit'],['Value'=>2,'Name'=>'Läuft'],['Value'=>3,'Name'=>'Fertig']]];}
$samples=[
    101=>['VariableType'=>0,'VariablePresentation'=>['PRESENTATION'=>'{60AE6B26-B3E2-BDB1-A3A1-BE232940664B}']],
    102=>['VariableType'=>2,'VariableCustomPresentation'=>['ICON'=>'battery-half','SUFFIX'=>'%'],'VariableProfile'=>'~Switch'],
    103=>['VariableType'=>1,'VariablePresentation'=>['OPTIONS'=>json_encode([['Value'=>4,'Caption'=>'Ein'],['Value'=>5,'Caption'=>'Aus']])]],
    104=>['VariableType'=>0,'VariableAction'=>71111],
    105=>['VariableType'=>0,'VariableCustomAction'=>1,'VariableAction'=>71111],
    106=>['VariableType'=>1],
    107=>['VariableType'=>0],
    108=>['VariableType'=>0,'VariableProfile'=>'~Battery'],
    109=>['VariableType'=>0,'VariableCustomPresentation'=>['ICON_TRUE'=>'battery-empty','OPTIONS'=>[['Caption'=>'Leer','Value'=>0]]]],
    110=>['VariableType'=>0,'VariablePresentation'=>['PROFILE'=>'~Switch']]
];
$m=new InfoCenter();
$m->Suggest('[]',0);
$list=array_column($m->fields['Suggestions'],null,'ID');
check(count($list)===9 && !isset($list[105]) && $list[104]['Kind']==='Schalter','Schaltaktion und deaktivierte Aktion');
check($list[101]['Hint']==='Schalterdarstellung' && $list[103]['Condition']==='Ein','Neue Darstellung und Enumeration');
check(str_starts_with($list[102]['Condition'],'< 20 %') && $list[106]['Condition']==='Wert festlegen','Prozent und unklare Akkustufen');
check($list[107]['Kind']==='Batterie' && $list[108]['Kind']==='Batterie' && $list[109]['Condition']==='Aus','Ident, Altprofil und invertierter Zustand');
$multi=new InfoCenter();
$multi->Suggest('[{"Source":103,"Body":"Entwurf"}]',0,'[101,102,101,103]');
check(count($multi->fields['Rules'])===3 && $multi->fields['Rules'][0]['Body']==='Entwurf' && array_column(array_slice($multi->fields['Rules'],1),'Enabled')===[true,true],'Mehrfachauswahl aktiv ohne Duplikate');
check(!array_intersect([101,102,103],array_column($multi->fields['Suggestions'],'ID')),'Übernommene IDs verschwinden');
$multi->Suggest('[]',0,'[101,102]',true);
$multi->Suggest('[]',0);
check(count($multi->fields['Suggestions'])===7 && !array_intersect([101,102],array_column($multi->fields['Suggestions'],'ID')),'Mehrere Vorschläge dauerhaft ignorieren');
$multi->Suggest('[]',-1);
check(count($multi->fields['Suggestions'])===9 && !array_filter(array_column($multi->fields['Suggestions'],'Picked')),'Ignorierte Zeilen ohne Häkchen wieder anzeigen');
$m->Suggest('[]',-101);
check(!in_array(101,array_column($m->fields['Suggestions'],'ID')),'Ignorieren');
$m->Suggest('[]',-1);
check(count($m->fields['Suggestions'])===9,'Ignorierliste leeren');
$m->Suggest('[{"Source":103,"Body":"Entwurf","Enabled":false}]',102);
$draft=$m->fields['Rules'];
check(count($draft)===2 && $draft[0]['Body']==='Entwurf' && !$draft[0]['Enabled'] && $draft[1]['Enabled'] && $draft[1]['Limit']==='20','Neuer Melder aktiv, deaktivierter Entwurf unverändert');
$m->Suggest(json_encode($draft),102);
check(count($m->fields['Rules'])===2 && count($m->fields['Suggestions'])===7,'Keine doppelten Vorschläge');

$form=json_decode(file_get_contents(__DIR__.'/../InfoCenter/form.json'),true,512,JSON_THROW_ON_ERROR);
$names=array_column($form['elements'],'name');
$panel=$form['elements'][1]['items'];
check(array_column(array_filter($form['elements'],static fn($f)=>$f['visible']??true),'caption')===['Melder','Melder suchen und hinzufügen','Batteriegrenzen','Nachrichtenkanäle'],'Einheitliche Bezeichnungen für die vier Bereiche');
check(!preg_match('/regel(?!mässig)/iu',json_encode($form,JSON_UNESCAPED_UNICODE)),'Einheitliche Meldertexte im Formular');
check(in_array('Rules',$names,true) && $panel[2]['name']==='Suggestions','Melder und Vorschläge im selben Formularbereich');
$buttons=[$panel[1],...$panel[3]['items']];
foreach ($buttons as $button) {
    $code=$button['onClick'];
    token_get_all('<?php '.$code,TOKEN_PARSE);
    check(str_starts_with($code,'if (!isset($Rules)') && str_contains($code,'return;') &&
        str_contains($code,'foreach ($Rules as $row)'),'Geschützter Zugriff – '.$button['caption']);
}

$fixture=[
  111=>['ObjectName'=>'Sensor','ObjectIdent'=>'BATTERY_OK'],
  112=>['ObjectName'=>'Sensor','ObjectIdent'=>'BatPercentRemaining'],
  113=>['ObjectName'=>'Batterie','ObjectIdent'=>'Battery'],
  114=>['ObjectName'=>'Fensterkontakt','ObjectIdent'=>'STATE'],
  115=>['ObjectName'=>'Wasserpumpe','ObjectIdent'=>'STATE'],
  116=>['ObjectName'=>'Licht','ObjectIdent'=>'STATE'],
  117=>['ObjectName'=>'FTP','ObjectIdent'=>'FTP'],
  118=>['ObjectName'=>'Batteriespannung','ObjectIdent'=>'BatteryVoltage']
];
foreach ($fixture as $id=>$obj) {
    $samples[$id]=['VariableType'=>in_array($id,[112,113,118])?1:0,'VariableAction'=>71111];
}
$samples[113]['VariablePresentation']=['OPTIONS'=>array_map(fn($n)=>['Value'=>$n,'Caption'=>"Stufe $n"],range(0,5))];
$values[118]=1.2;
$samples[118]['VariableValue']=1.2;
$m->Suggest('[]',0);
$list=array_column($m->fields['Suggestions'],null,'ID');
check($list[111]['Condition']==='Aus' && str_contains($list[112]['Hint'],'Matter'),'Invertierte Meldung und Matter');
check($list[113]['Condition']==='≤ 1, leer 0' && $list[118]['Condition']==='Warnung < 1,15 V','Batteriestufen und Spannung');
check(array_values(array_intersect(array_keys($list),[114,115,116,117]))===[114,115,116,117],'Schalter priorisieren');
$out=[];
$m->targets=[['VisuID'=>2]];
$m->rules=[['Source'=>102,'Enabled'=>true,'BatteryMode'=>'Prozent','Priority'=>'Warnung']];
$m->ApplyChanges();
foreach ([20,19,15,5,4,0] as $v) {
    $values[102]=$v;
    $m->Tick();
}
check(count($out)===2 && str_starts_with($out[0][1],'Warnung') && str_starts_with($out[1][1],'Alarm'),'Schwach unter 20 und leer bis 5 ohne doppelte Meldung');
$beforeJump=$out;
foreach ([25,5,4,3] as $values[102]) $m->Tick();
check(count($out)===3 && str_starts_with($out[2][1],'Alarm'),'Direkter Sprung von 25 auf 5 Prozent sendet nur einen Alarm');
$out=$beforeJump;
$m->rules[0]['BatteryMode']='Prozent kritisch';
$m->ApplyChanges();
$values[102]=29;
$m->Tick();
check(count($out)===2,'Bisheriger Prozentmelder verwendet normale Grenze');
$m->limits['LowPercent']=35;
$m->rules[0]['BatteryMode']='Matter 0–200';
$m->ApplyChanges();
$values[102]=69;
$m->Tick();
check(count($out)===3 && str_contains($out[2][2],'34.5'),'Angepasster Grenzwert und Matter-Skalierung');
$before=$m->history;
$out=[];
$row=json_encode(['Source'=>102,'Enabled'=>false,'Body'=>'Stand {wert}','Sound'=>'duck']);
$m->TestRule('[2,3,2]',$row);
check(array_column($out,0)===[2,3],'Kanaltest einmal je Visu');
check($out[0][2]==='Stand 69' && $out[1][3]==='duck' && $out[0][1]==='TEST – Tür' && $out[0][1]===$out[1][1] && $before===$m->history,'Identischer Testtitel und unveränderter Versandstatus');
check(str_contains($m->TestRule('[]',$row),'auswählen') && count($out)===2,'Kein Test ohne Ziel');
check(str_contains($m->TestRule('[2]','{}'),'Melder') && count($out)===2,'Kein Versand ohne Melder');
check(!str_contains(json_encode($form),'PZST_TestRule') && !str_contains(json_encode($form),'Markierten Melder testen'),'Kein Sammeltest unter der Melderliste');

$m=new InfoCenter();
$m->Suggest('[]',118);
$volt=$m->fields['Rules'][0];
$volt['Enabled']=true;
$m->rules=[$volt];
$m->ApplyChanges();
check($m->status===102 && $volt['CellType']==='V1p5','Automatischer Melder für 1,5-V-Alkali');
$out=[];
foreach ([1.15,1.14,1.05,1.04] as $values[118]) $m->Tick();
check(count($out)===2 && str_contains($out[0][2],'1.14 V') && str_starts_with($out[1][1],'Alarm'),'Wechsel unter 1,15 V und leer bei 1,05 V');
$m->rules=[];
foreach ([['Sensor 2 × AA',2.9,'Alk2','2.3'],['CR2032',2.85,'Lithium','2.58'],['Sensor',2.9,'Alk2','2.3'],
    ['RuuviTag Pro',2.2,'Lithium','2.58'],['CR2477T',2.7,'Lithium','2.58'],['Shelly BLU Motion',2.9,'Lithium','2.58'],
    ['Sensor 3xAAA',3.3,'Alk3','3.45'],['Sensor 4 × 1,5 V',4.2,'Alk4','4.6'],['Sensor 9 V',7.8,'V9','7.335'],
    ['PontosBase',6.9,'V9','7.335'],['Sensor 12 V',11,'V12','9.833'],['Sensor 7,5 V',6.1,'Alk5','5.75'],['Sensor 10.5 V',8.2,'Alk7','8.05'],['6 x AA',9.1,'Series6','6.9'],['8 × AAA',12.2,'Series8','9.2'],['A23',10.8,'V12','9.833'],['SR44',1.4,'Unknown','']] as [$label,$v,$key,$limit]) {
    $fixture[118]['ObjectName']=$label;
    $samples[118]['VariableValue']=$v;
    $m->Suggest('[]',118);
    $draft=$m->fields['Rules'][0];
    check($draft['CellType']===$key && $draft['Limit']===$limit && $draft['Enabled'],'Vorschlag '.$label);
}
$volt['BatteryMode']='Volt kritisch';
$m->rules=[$volt];
$m->ApplyChanges();
$values[118]=1.18;
$m->Tick();
check(count($out)===2,'Bisheriger Spannungsmelder verwendet normale Grenze');
$m->volts['VoltV1p5Low']=1.25;
$values[118]=1.5;
$m->Tick();
$values[118]=1.24;
$m->Tick();
check(count($out)===3,'Eigene Voltgrenze');
$m->volts['VoltV1p5Empty']=1.3;
$m->ApplyChanges();
check($m->status===201,'Ungültige Spannungsgrenzen abweisen');
$fixture[118]['ObjectName']='Akku Li-Ion';
$m->Suggest('[]',0);
check(!in_array(118,array_column($m->fields['Suggestions'],'ID')),'Akku nicht als Spannungsmelder vorschlagen');

$limits=json_decode((new InfoCenter())->GetConfigurationForm(),true)['elements'][2]['items'];
$expectedVolts=['Lithium'=>[2.58,2.3],'V1p5'=>[1.15,1.05],'V1p55'=>[1.4,1.3],'V3'=>[2.58,2.3],'V4p5'=>[3.9,3.525],'V6'=>[5.16,4.6],'V9'=>[7.335,6.3],'V12'=>[9.833,8.75]];
check((new ReflectionClass(InfoCenter::class))->getConstant('VOLTS')===$expectedVolts,'Grenzen für Lithium, Alkali, SR44 und ältere Gruppen');
check($limits[2]['items'][1]['name']==='LowPercent' && count($limits)===8 && !str_contains(json_encode($limits),'V1p55'),'Prozent und genau vier Batterietypen');
foreach (['V1p5','Lithium','V9','V12'] as $i=>$cell) {
    check(array_column($limits[4+$i]['items'],'name')===['Volt'.$cell.'Low','Volt'.$cell.'Empty'],'Grenzwerte für '.$cell);
}
$packTest=new InfoCenter();
$packLimits=new ReflectionMethod(InfoCenter::class,'thresholds');
$packPreview=new ReflectionMethod(InfoCenter::class,'limitPreview');
foreach (range(1,8) as $count) {
    $rowPack=['BatteryMode'=>'Volt','CellType'=>array_search($count,(new ReflectionClass(InfoCenter::class))->getConstant('ALKALINE'),true)];
    check($packLimits->invoke($packTest,$rowPack)===[round(1.15*$count,3),round(1.05*$count,3)]
        && $packPreview->invoke($packTest,$rowPack,['VoltV1p5Low'=>1.175])===str_replace('.',',',(string)round(1.175*$count,3)).' V',
        'Grenzen und Vorschau für '.$count.' Alkalizellen');
}
$packTest->volts=['VoltV1p5Low'=>1.2,'VoltV1p5Empty'=>1.1,'VoltV3Empty'=>2.3000000000000003];
$fixture[118]['ObjectName']='Keller\\Gefrierschrank (RuuviTag Pro)\\Batteriespannung';
$packTest->rules=[['CellType'=>'V3','BatteryMode'=>'Volt']+$volt];
$mapped=json_decode($packTest->GetConfigurationForm(),true)['elements'][0]['values'][0];
check($mapped['CellType']==='Lithium' && $mapped['LimitPreview']==='2,58 V'
    && $packLimits->invoke($packTest,$mapped)===[2.58,2.3],'RuuviTag übernimmt eigene Lithiumgrenzen auch bei Rundungsabweichungen');
$fixture[118]['ObjectName']='Sensor';
$mapped=json_decode($packTest->GetConfigurationForm(),true)['elements'][0]['values'][0];
check($mapped['CellType']==='Alk2' && $mapped['LimitPreview']==='2,4 V'
    && $packLimits->invoke($packTest,$mapped)===[2.4,2.2],'Vorhandener 3-V-Melder nutzt beide geänderten Zellgrenzen');
$packTest->volts['VoltV3Low']=2.44;
$customForm=json_decode($packTest->GetConfigurationForm(),true);
$mapped=$customForm['elements'][0]['values'][0];
check($mapped['CellType']==='V3'
    && $mapped['LimitPreview']==='2,44 V','Bewusst geänderte ältere Spannungsgrenzen bleiben erhalten');
$fixture[118]['ObjectName']='Akku Li-Ion';
foreach ([
    ['PontosBase','Alk6','V9',7.335,6.3],['PontosBase','Series6','Series6',7.2,6.6],
    ['A23','Alk8','V12',9.833,8.75],['Sensor 8 x AA','Alk8','Series8',9.6,8.8],
    ['Sensor 6 x AAA','Alk6','Series6',7.2,6.6]
] as [$name,$oldType,$newType,$warn,$alarm]) {
    $fixture[118]['ObjectName']=$name;
    $packTest->rules=[['CellType'=>$oldType,'BatteryMode'=>'Volt']+$volt];
    $mapped=json_decode($packTest->GetConfigurationForm(),true)['elements'][0]['values'][0];
    check($mapped['CellType']===$newType && $packLimits->invoke($packTest,$mapped)===[$warn,$alarm],
        'Block und Reihenschaltung unterscheiden · '.$name.' · '.$oldType);
}
$fixture[118]['ObjectName']='Akku Li-Ion';
$legacyTest=new InfoCenter();
foreach (['Pair'=>'Alk2','Coin'=>'Lithium','AAli'=>'V1p5','V3'=>'Alk2','V4p5'=>'Alk3','V6'=>'Alk4','V9'=>'V9','V12'=>'V12','V1p55'=>'V1p55'] as $old=>$new) {
    $legacyTest->rules=[['CellType'=>$old]+$volt];
    $legacyTest->ApplyChanges();
    $mapped=json_decode($legacyTest->GetConfigurationForm(),true)['elements'][0]['values'][0];
    check($legacyTest->status===102 && $mapped['CellType']===$new,'Bestehende Spannungsmelder übernehmen '.$old);
}
check(!preg_match('/kritisch|Critical|wichtige Geräte/i',json_encode($form, JSON_UNESCAPED_UNICODE)),'Keine Sondergrenzen im Formular');

$samples[201]=['VariableType'=>1,'VariableCustomProfile'=>'Program'];
$samples[202]=['VariableType'=>0,'VariableCustomPresentation'=>['OPTIONS'=>[['Value'=>false,'Caption'=>'Geschlossen'],['Value'=>true,'Caption'=>'Offen']]]];
$samples[203]=['VariableType'=>3];
$m=new InfoCenter();
function editorFields(array $form): array {
    $fields=[];
    foreach ($form as $field) {
        $fields[]=$field;
        if (str_starts_with($field['name'],'Channel') && $field['type']==='ExpansionPanel') {
            foreach ($field['items'] as $item) {
                $fields[]=$item;
                if ($item['name']==='PreviewDisplayRow') {
                    array_push($fields,...$item['items']);
                }
            }
        }
    }
    return $fields;
}
function editor($id,$op) {
    global $m;
    return array_column(editorFields(json_decode($m->RuleForm($id,$op,'Manuell',''),true)),null,'name');
}
$dialog=editor(201,'Status 3');
check($dialog['State']['options'][0]['caption']==='Bereit (0)' && !$dialog['Limit']['visible'],'Status 0 im klassischen Profil');
check(editor(103,'Status 4')['State']['options'][0]['caption']==='Ein (4)','Neue Aufzählung');
check(editor(202,'Aus')['State']['options'][1]['caption']==='Geschlossen' && !editor(202,'Aus')['Limit']['visible'],'Boolesche Beschriftung');
check(count(editor(203,'=')['Op']['options'])===2 && editor(4,'<')['Limit']['visible'],'Freie Text- und Zahlenvergleiche');
$m->rules=[['Enabled'=>true,'Source'=>201,'Op'=>'Status 3','Body'=>'{wert} ({roh})','Clear'=>'{wert}']];
$m->ApplyChanges();
$out=[];
foreach ([0,2,3,3,0] as $values[201]) $m->Tick();
check(array_column($out,2)===['Fertig (3)','Bereit'],'Statusmelder und Entwarnung mit Beschriftung');
$values[202]=false;
$m->TestRule('[2]',json_encode(['Source'=>202,'Body'=>'{wert}']));
check($out[2][2]==='Geschlossen','Beschriftung beim Test');
$m->SourceChanged(201);
check($m->fields['Op']==='=' && $m->fields['State']==='Status 3' && $m->fields['GroupName']==='Fertigmelder','Läuft und Fertig erkennen den Programmstatus ohne Gerätenamen');
$m->ConditionChanged('>');
check($m->fields['Limit']===true,'Wert nur bei freiem Vergleich');
$dynamic=json_decode($m->GetConfigurationForm(),true);
token_get_all('<?php '.$dynamic['elements'][0]['form'],TOKEN_PARSE);
check(!preg_match('/Presence|Delay|Repeat|Cooldown|Until|Away/',json_encode($dynamic)),'Keine Zeit- und Anwesenheitsfelder');

$m=new InfoCenter();
$m->targets=[['VisuID'=>2],['VisuID'=>3]];
$values[1]=true;
$values[5]=false;
$row=['Enabled'=>true,'Source'=>1,'Clear'=>'Zu'];
$m->rules=[$row+['Body'=>'</script>Sensor'],['Enabled'=>true,'Source'=>5]];
$m->ApplyChanges();
$m->TestRule('[2]',json_encode($row));
$m->Tick();
check(count($m->tile['groups'][0]['items'])===1 && !str_contains($m->GetVisualizationTile(),'</script>Sensor'),'Eine Live-Meldung für beide Visus mit sicherer Einbettung');
check(!isset($m->tile['tasks']) && !str_contains($m->GetVisualizationTile(),'CompleteTasks'),'Keine separate Aufgabenliste');
$values[1]=false;
$m->Tick();
check(!$m->tile,'Letzte inaktive Meldung ohne Gruppe verschwindet');
$values[1]=$values[5]=true;
$m->Tick();
check(count($m->tile['groups'][0]['items'])===2,'Zwei aktive Meldungen unter gemeinsamer Rubrik');
$values[5]=false;
$m->Tick();
check(count($m->tile['groups'][0]['items'])===1,'Entwarnung entfernt die betroffene Meldung');
$m->rules=[['Source'=>102,'Enabled'=>true,'GroupName'=>'Batterien','BatteryMode'=>'Prozent','Priority'=>'Warnung']];
$m->ApplyChanges();
$values[102]=15;
$m->Tick();
check($m->tile['groups'][0]['items'][0]['priority']==='Warnung','Aktive Warnung unter Batterien');
check($m->tile['groups'][0]['items'][0]['value']==='Batterie wechseln · 15 %','Kachel zeigt Wechselhinweis mit Prozentwert');
$values[102]=5;
$m->Tick();
check(count($m->tile['groups'][0]['items'])===1 && $m->tile['groups'][0]['items'][0]['priority']==='Alarm','Alarm ersetzt Warnung ohne zweite Zeile');
check($m->tile['groups'][0]['items'][0]['value']==='Batterie leer · 5 %','Kachel zeigt Alarm mit Prozentwert');
$tileBattery=new InfoCenter();
foreach ([
    [118,'Volt','Lithium',2.5,'Batterie wechseln · 2,50 V'],
    [118,'Volt','Lithium',2.3,'Batterie leer · 2,30 V'],
    [118,'Volt','V9',7.334,'Batterie wechseln · 7,334 V'],
    [102,'Matter 0–200','Unknown',31,'Batterie wechseln · 15,5 %'],
    [113,'Batteriestufen','Unknown',1,'Batterie wechseln · Stufe 1'],
    [1,'Manuell','Unknown',true,'Batterie wechseln']
] as [$source,$mode,$cell,$sample,$expected]) {
    $oldSample=$values[$source]??null;
    $values[$source]=$sample;
    $tileBattery->rules=[['Source'=>$source,'Enabled'=>true,'AutoPush'=>false,'GroupName'=>'Batterien',
        'Op'=>$mode==='Manuell'?'Ein':'<','Limit'=>'1','StageEmpty'=>'0','BatteryMode'=>$mode,'CellType'=>$cell,'Priority'=>'Warnung']];
    $tileBattery->ApplyChanges();
    $tileBattery->Tick();
    check(($tileBattery->tile['groups'][0]['items'][0]['value']??'')===$expected,'Batteriekachel · '.$expected);
    $values[$source]=$oldSample;
}

$m=new InfoCenter();
$m->rules=[['Enabled'=>true,'Source'=>202,'Op'=>'Ein','GroupName'=>'Fenster','AutoPush'=>false],
           ['Enabled'=>true,'Source'=>5,'Op'=>'Ein','GroupName'=>'Eigene Gruppe','CustomGroup'=>'Wasseralarme','Priority'=>'Alarm']];
$m->targets=[['VisuID'=>2],['VisuID'=>3],['VisuID'=>2]];
$values[202]=false;
$values[5]=false;
$out=[];
$m->ApplyChanges();
$m->Tick();
check(count($m->tile['groups'])===2 && !$m->tile['groups'][0]['items'],'Leere Gruppe');
$quiet=$m->tile['groups'][1];
check($quiet['ok'] && $quiet['summary']==='Keine aktiven Wasseralarme' && $quiet['name']==='Wasseralarme','Eigene Gruppe mit Haken, Namen und Status');
$customTable=json_decode($m->GetConfigurationForm(),true)['elements'][0];
$groupCols=array_column($customTable['columns'],null,'name');
check(!$groupCols['GroupName']['visible'] && $groupCols['GroupPreview']['visible'] && !$groupCols['GroupPreview']['save']
    && $customTable['values'][1]['GroupPreview']===$quiet['name'] && $customTable['values'][1]['GroupName']==='Eigene Gruppe',
    'Melderliste zeigt denselben Gruppennamen wie die Kachel und erhält die Auswahl im Editor');
$customTest=new InfoCenter();
$customTest->rules=[$m->rules[1],['Source'=>202,'GroupName'=>'Wasseralarme']+$m->rules[1]];
$customTest->ApplyChanges();
check(count($customTest->tile['groups'])===1 && $customTest->tile['groups'][0]['total']===2,
    'Erstellte und erneut ausgewählte eigene Gruppe teilen eine Rubrik in der Kachel');
$orderTest=new InfoCenter();
$orderTest->useMelderOrder=true;
$orderTest->rules=[
    ['Source'=>1,'Enabled'=>true,'GroupName'=>'Hinweise','Op'=>'Ein','AutoPush'=>false,'GateRows'=>[['GateID'=>5,'GateOp'=>'Ein']]],
    ['AutoPush'=>false]+$m->rules[1],
    ['Source'=>202,'Enabled'=>true,'GroupName'=>'Hinweise','Op'=>'Ein','AutoPush'=>false]
];
$orderTest->ApplyChanges();
$orderList=json_decode($orderTest->GetConfigurationForm(),true)['elements'][0];
check($orderList['changeOrder'] && !isset($orderList['sort']),'Drag-and-drop in der Melderliste aktiviert');
check(array_column($orderTest->tile['groups'],'name')===['Hinweise','Wasseralarme'] && $orderTest->tile['groups'][0]['ok']
    && $orderTest->tile['groups'][0]['summary']==='Keine aktiven Hinweise','Erster aktivierter Melder bestimmt die Gruppenposition auch bei gesperrter Zusatzbedingung');
$orderTest->rules=array_reverse($orderTest->rules);
$values[202]=true;
$orderTest->ApplyChanges();
check(!$orderTest->tile['groups'][0]['ok'] && count($orderTest->tile['groups'][0]['items'])===1,'Aktiver Hinweis erscheint in der Kachel');
$values[202]=false;
$missingGroup=new InfoCenter();
$missingGroup->rules=[['Source'=>9999,'AutoPush'=>false]+$m->rules[1]];
$missingGroup->ApplyChanges();
$missing=$missingGroup->tile['groups'][0];
check(!$missing['ok'] && $missing['invalid']===1,'Kein Haken bei fehlender Variable in eigener Gruppe');
$values[202]=true;
$m->MessageSink(0,202,VM_UPDATE,[true,true]);
check(!$out && $m->tile['groups'][0]['items'][0]['value']==='Offen','Nur offene Fenster ohne Push');
$values[5]=true;
$m->Tick();
check(count($out)===2 && !isset($m->tile['tasks']) && count($m->tile['groups'][1]['items'])===1,'Alarm und Anzeige ohne Mehrfacheintrag');
check(!$m->tile['groups'][1]['ok'] && $m->tile['groups'][1]['name']==='Wasseralarme','Eigene Gruppe mit Alarm ohne grünen Haken');
$html = $m->GetVisualizationTile();
check(!str_contains($html,'Gruppenalarm senden') && !str_contains($html,'GroupAlarm'),'Kachel ohne manuellen Gruppenalarm');
check(!str_contains($html,'id="confirm"'),'Kein Bestätigungsdialog in der Kachel');
$values[202]=false;
$m->MessageSink(0,202,VM_UPDATE,[false,true]);
check(count($out)===2 && !$m->tile['groups'][0]['items'],'Geschlossener Kontakt verschwindet ohne weiteren Versand');
$m->targets=[];
$m->rules=[$m->rules[0]];
$m->ApplyChanges();
check($m->status===102 && isset($m->watch[202]),'Reine Gruppenanzeige ohne Pushziel');
$dialog=editor(202,'Ein');
check(in_array('Tür-/Fensterkontakte',array_column($dialog['GroupName']['options'],'value')),'Gruppenauswahl');

$m->PushChanged(false);
check($m->fields['SoundVisible']===false && $m->fields['BodyVisible']===false,'Nur Anzeige blendet Pushfelder aus');

$fixture[301]=['ObjectName'=>'Fensterschalter Bad','ObjectIdent'=>'STATE'];
$samples[301]=['VariableType'=>1,'VariableCustomPresentation'=>['OPTIONS'=>[['Value'=>0,'Caption'=>'Geschlossen'],['Value'=>1,'Caption'=>'Geöffnet']]]];
foreach ([302=>'WATERLEVEL_DETECTED',303=>'MOISTURE_DETECTED',304=>'ALARMSTATE'] as $i=>$ident) {
    $fixture[$i]=['ObjectName'=>'Wassersensor Küche','ObjectIdent'=>$ident];
    $samples[$i]=['VariableType'=>0,'VariableCustomPresentation'=>['OPTIONS'=>[['Value'=>false,'Caption'=>'OK'],['Value'=>true,'Caption'=>'Alarm']]]];
}
$m=new InfoCenter();
$m->Suggest('[]',0);
$list=array_column($m->fields['Suggestions'],null,'ID');
check($list[301]['GroupLabel']==='Tür-/Fensterkontakte' && $list[301]['Delivery']==='Nur Liste' && $list[301]['Condition']==='Geöffnet','Offene Fenster nur anzeigen');
check($list[302]['Delivery']==='Push · Alarm' && $list[302]['GroupLabel']==='Warnmeldungen','Wasseraustritt mit Alarm');
check($list[303]['Delivery']==='Push · Alarm' && $list[304]['Delivery']==='Nur Liste','Feuchtigkeit mit Alarm, Sammelstatus ohne Push');
check($list[102]['Delivery']==='Push · Warnung' && $list[107]['GroupLabel']==='Batterien','Batterien mit Warnung');
$m->SourceChanged(301);
check($m->fields['Op']==='=' && $m->fields['State']==='Status 1' && $m->fields['AutoPush']===false,'Manuelle Fensterauswahl');
$m->SourceChanged(302);
check($m->fields['AutoPush']===true && $m->fields['Priority']==='Alarm' && $m->fields['Sound']==='alarm','Manuelle Wassererkennung');

$fixture[305]=['ObjectName'=>'Küche Fenster','ObjectIdent'=>'STATE'];
$fixture[306]=['ObjectName'=>'Schiebetür','ObjectIdent'=>'STATE'];
$samples[305]=$samples[306]=$samples[301];
$m->Search('[]',-2,'[]',false,false,json_encode([301=>false,305=>false,306=>false]));
$draft=$m->fields['Rules'];
check(array_column($draft,'Source')===[301,306,305] && $draft[0]['Enabled'] && !$draft[1]['AutoPush'],'Nur sichere Kontakte gesammelt übernehmen');

check(count($draft)===3 && $draft[1]['GroupName']==='Tür-/Fensterkontakte','Tür und Fenster gemeinsam gruppieren');
$m->Suggest(json_encode($draft),-4);
$draft=$m->fields['Rules'];
check(count($draft)===5 && $draft[3]['Source']===302 && $draft[4]['Source']===303 && $draft[4]['AutoPush'],'Wasser und Feuchtigkeit als Alarm übernehmen');
$m->Search(json_encode($draft),-2,'[]',false,false,json_encode([301=>false,305=>false,306=>false]));
check(count($m->fields['Rules'])===5,'Keine doppelten Gruppenimporte');

$m->rules=[$draft[4]];
$values[303]=false;
$out=[];
$m->ApplyChanges();
$m->Tick();
check(!$out,'Kein Alarm bei trockenem Sensor');
$values[303]=true;
$m->MessageSink(0,303,VM_UPDATE,[true,true]);
$m->Tick();
check(count($out)===1 && $out[0][1]==='Alarm – Feuchtigkeit erkannt' && $out[0][4]==='alarm','Feuchtigkeit löst sofort genau einen Alarm aus');

$m=new InfoCenter();
$m->rules=array_slice($draft,0,4);
foreach ([301,305,306,302] as $id) $values[$id]=0;
$values[302]=false;
$m->ApplyChanges();
$summary=array_column($m->tile['groups'],'summary','name');
check($summary['Tür-/Fensterkontakte']==='Alle Tür-/Fensterkontakte geschlossen' && count($summary)===2,'Geschlossene Kontakte zusammengefasst');
check($summary['Warnmeldungen']==='Keine aktiven Warnmeldungen','Wasserstatus ohne Alarm');
$values[305]=1;
$m->Tick();
check(count($m->tile['groups'][0]['items'])===1 && $m->tile['groups'][0]['items'][0]['source']==='Küche Fenster','Nur offenes Fenster sichtbar');
$values[305]=2;
$m->Tick();
check(!str_contains($m->tile['groups'][0]['summary'],'geschlossen'),'Keine Entwarnung für unbekannten Zustand');
$values[305]=0;
$samples[301]['VariableUpdated']=0;
$m->Tick();
check(str_contains($m->tile['groups'][0]['summary'],'nicht verfügbar'),'Keine Entwarnung bei fehlenden Daten');

$m=new InfoCenter();
$m->rules=[['Source'=>301,'Enabled'=>false],['Source'=>305,'Enabled'=>true,'AutoPush'=>false,'GroupName'=>'Fenster','Op'=>'Status 1']];
$m->Suggest('[{"Source":"306","Enabled":false}]',0);
$ids=array_column($m->fields['Suggestions'],'ID');
check(!array_intersect([301,305,306],$ids) && in_array(302,$ids),'Gespeicherte, deaktivierte und ungespeicherte IDs filtern');
$m->ApplyChanges();
$m->SetBuffer('Reachability',json_encode([305=>['flag'=>5]]));
$values[5]=true;
$m->Tick();
check(str_contains($m->tile['groups'][0]['issues'][0],'nicht erreichbar'),'Kommunikation gestört');
$values[5]=false;
$m->Tick();
check($m->tile['groups'][0]['summary']==='Alle Tür-/Fensterkontakte geschlossen','Erreichbarkeit wiederhergestellt');
unset($samples[305]);
$m->Tick();
check(str_contains($m->tile['groups'][0]['issues'][0],'Küche Fenster (#305)') && str_contains($m->tile['groups'][0]['issues'][0],'gelöscht'),'Gelöschte Variable mit Name und ID');

$fixture[600]=['ObjectName'=>'Obergeschoss\Schlafzimmer\Fensterschalter Bett\Batterie'];
$samples[600]=['VariableType'=>1,'VariableUpdated'=>1];
$values[600]=100;
$out=[];
$bat=['Source'=>600,'Enabled'=>true,'Title'=>'Batterie','GroupName'=>'Batterien','Priority'=>'Warnung',
    'BatteryMode'=>'Prozent','Body'=>'Batterie prüfen – {name} ({wert})'];
$m->TestRule('[2]',json_encode($bat));
check($out[0][1]==='TEST – Batterie in Ordnung' && $out[0][2]==="Fenster Bett · Schlafzimmer · Obergeschoss\nBatteriestand · 100 %",'Gesunde Batterie im Test mit Gerät, Raum und Prozent');
$m->targets=[['VisuID'=>2]];
$m->rules=[$bat];
$m->ApplyChanges();
$values[600]=10;
$m->Tick();
check($out[1][1]==='Warnung – Batterie wechseln' && str_contains($out[1][2],'10 %'),'Push mit aktuellem Batterietext');
check(!isset($m->tile['groups'][0]['items'][0]['taskId']),'Batterie ohne separate Quittierung');
check($m->tile['groups'][0]['items'][0]['device']==='Fenster Bett · Schlafzimmer · Obergeschoss','Gerät und Standort in der Live-Gruppe');
$m->rules=[$bat,['Body'=>'Batterie wechseln – {name} ({wert} V)']+$bat,['Body'=>'Mein eigener Text']+$bat];
$batteryList=json_decode($m->GetConfigurationForm(),true)['elements'][0];
check(!$batteryList['loadValuesFromConfiguration'] && array_column($batteryList['values'],'Body')===['{meldung}','{meldung}','Mein eigener Text'],'Beide alten Batterievorlagen vereinheitlicht, eigene Texte bleiben');
$m->rules=[$batteryList['values'][0]];
$m->ApplyChanges();
$m->Tick();
check(count($out)===2 && count($m->tile['groups'][0]['items'])===1,'Vorlagenwechsel erhält Anzeige ohne erneuten Versand');
$values[600]=0;
$m->Tick();
check($out[2][1]==='Alarm – Batterie leer','Leere Batterie eskaliert ohne doppelten Hinweis');
$values[600]=100;
$m->TestRule('[2]',json_encode(['Title'=>'Mein Titel','Body'=>'{gerät} / {anzeige} / {wert}']+$bat));
check($out[3][1]==='TEST – Mein Titel' && $out[3][2]==='Fenster Bett / 100 % / 100','Eigene Texte mit formatiertem und einfachem Wert');

$values[202]=false;
$m->TestRule('[2]',json_encode(['Source'=>202,'Title'=>'Kontakt','GroupName'=>'Fenster','Op'=>'Ein']));
check($out[4][1]==='TEST – Fenster geschlossen','Fensterzustand aus Assoziation');
$values[303]=false;
$m->TestRule('[2]',json_encode($draft[4]));
check($out[5][1]==='TEST – Keine Feuchtigkeit','Test bei trockenem Sensor');
$samples[600]['VariableUpdated']=0;
$m->TestRule('[2]',json_encode($bat));
check($out[6][1]==='TEST – Noch kein Messwert','Kein falsches OK bei fehlendem Messwert');

$m->rules=[['BatteryMode'=>'Volt']+$volt];
$m->rules[0]['CellType']='V3';
$optional=json_decode($m->GetConfigurationForm(),true)['elements'][2];
check(!$optional['expanded'] && $optional['items'][5]['items'][0]['caption']==='3 V Lithium' && !str_contains(json_encode($optional),'VoltPair'),'3 V direkt unter den Batteriegrenzen');

$m=new InfoCenter();
$out=[];
$samples[700]=['VariableType'=>2,'VariableUpdated'=>1];
$fixture[700]=['ObjectName'=>'Keller\Waschmaschine\Leistung'];
$values[700]=1;
$finish=['Enabled'=>true,'Source'=>700,'Op'=>'<','Limit'=>'5','GroupName'=>'Fertigmelder'];
$m->rules=[$finish];
$m->ApplyChanges();
$m->Tick();
check(!$out && !$m->tile['groups'][0]['items'],'Standby beim Aktivieren bleibt still');
foreach ([100,1,5] as $values[700]) $m->Tick();
check(!$out && !str_contains($m->history,'belowSince'),'Kurze Pause und Grenzwert setzen Wartezeit zurück');
$values[700]=2;
$m->Tick();
check(!$out && str_contains($m->history,'belowSince'),'Wartezeit startet beim Unterschreiten');
$hist=json_decode($m->history,true);
// The simulated finishes two minutes ago must be today even for midnight CI runs.
if (date('H:i') < '00:05' || date('H:i') > '23:55') {
    date_default_timezone_set((int)gmdate('G') < 12 ? 'Etc/GMT-6' : 'Etc/GMT+6');
}
$hist[array_key_first($hist)]['belowSince']=time()-121;
$m->history=json_encode($hist);
$m->Tick();
$m->ApplyChanges();
$m->Tick();
check(count($out)===1 && $out[0][1]==='Info – Fertig' && str_contains($out[0][2],'Waschmaschine') && count($m->tile['groups'][0]['items'])===1,'Fertig nach Wartezeit, kein Doppelversand nach Übernehmen');
$m->rules=[['FinishMinutes'=>0]+$finish];
$m->ApplyChanges();
foreach ([1,30,1,1,40,2] as $values[700]) $m->Tick();
check(count($out)===3,'Pro Lauf genau eine Meldung ohne Verzögerung');
$m->rules=[['Source'=>201,'Op'=>'Status 3']+$finish];
$values[201]=3;
$m->ApplyChanges();
foreach ([3,2,3,3] as $values[201]) $m->Tick();
check(count($out)===4 && str_contains($out[3][2],'fertig'),'Fertig über Statusassoziation');
$m->rules=[['Source'=>1,'Op'=>'Aus','AutoPush'=>false]+$finish];
$values[1]=false;
$m->ApplyChanges();
$m->Tick();
check(!$m->tile['groups'][0]['items'],'Nur Liste ohne fiktive Fertigmeldung');
foreach ([true,false] as $values[1]) $m->Tick();
check(count($out)===4 && str_starts_with($m->tile['groups'][0]['items'][0]['value'],'Fertig'),'Fertig bei Aus ohne Push');

$editor=array_column(editorFields(json_decode($m->RuleForm(700,'<=','Manuell','2.8','Fertigmelder'),true)),null,'name');
check(!$editor['Finish']['visible'] && $editor['FinishMinutes']['visible'] && in_array('Fertigmelder',array_column($editor['GroupName']['options'],'value')),'Gruppe statt Schalter mit Wartezeit');
$m->GroupChanged('Fertigmelder','<=');
check($m->fields['FinishMinutesVisible'] && $m->fields['LimitVisible'],'Wartezeit beim Gruppenwechsel');
$m->ConditionChanged('Status 3','Fertigmelder');
check(!$m->fields['FinishMinutesVisible'],'Keine Wartezeit bei Status');
$m->GroupChanged('Geräte','<=');
check(!$m->fields['FinishMinutesVisible'] && !$m->fields['Finish'],'Gruppenwechsel beendet Fertigmodus');
$m->rules=[['GroupName'=>'Haushalt','Finish'=>true,'FinishMinutes'=>0]+$finish];
$values[700]=1;
$m->ApplyChanges();
foreach ([1,10,1] as $values[700]) $m->Tick();
check(count($out)===5 && $out[4][1]==='Info – Fertig','Alte Fertigmelder bleiben funktionsfähig');

class OutputTest extends InfoCenter {
    public array $requests=[], $settings=[];
    public bool $accept=true;
    function ReadPropertyString($k) {
        return in_array($k,['Targets','Rules','MailTargets']) ? parent::ReadPropertyString($k) : ($this->settings[$k] ?? '');
    }
    protected function sendJSON(string $url, array $headers, array $payload): array {
        $this->requests[]=[$url,$headers,$payload];
        if (!$this->accept) return ['success'=>false,'error'=>'test-secret'];
        if (str_starts_with($url,'https://api.pushover.net/1/')) return ['status'=>1];
        return ['success'=>isset($payload['speech']) ? true : ['id'=>'42']];
    }
}
$settings=['LaMetricURL'=>'http://clock.local:8080','LaMetricKey'=>'test-key','VoiceURL'=>'https://api-v3.voicemonkey.io/announce','VoiceToken'=>'test-secret','VoiceDevice'=>'kitchen','VoiceSpeakers'=>json_encode([['DeviceID'=>'kitchen','Speaker'=>'Küche','Selected'=>true]])];
for ($mask=1;$mask<=7;$mask++) {
    $m=new OutputTest();
    $m->settings=$settings;
    $out=[];
    $push=(bool)($mask&1);
    $display=(bool)($mask&2);
    $voice=(bool)($mask&4);
    $m->targets=$push?[['VisuID'=>2],['VisuID'=>3],['VisuID'=>2]]:[];
    $row=['Source'=>1,'Enabled'=>true,'AutoPush'=>$push,'ToLaMetric'=>$display,'VoiceTarget1'=>'kitchen','ToVoiceMonkey'=>$voice];
    $m->rules=[$row];
    $values[1]=false;
    $m->ApplyChanges();
    $values[1]=true;
    $m->Tick();
    $m->Tick();
    check(count($out)===($push?2:0) && count($m->requests)===(int)$display+(int)$voice && count($m->tile['groups'][0]['items'])===1,'Ausgabekombination '.$mask.' mit nur einer Gruppenzeile');
}
[$clock,$speaker]=$m->requests;
check($clock[0]==='http://clock.local:8080/api/v2/device/notifications' && in_array('Authorization: Basic '.base64_encode('dev:test-key'),$clock[1]) && isset($clock[2]['model']['frames'][0]['text']),'Lokale LaMetric-API');
check($speaker[0]===$settings['VoiceURL'] && $speaker[2]['token']==='test-secret' && $speaker[2]['device']==='kitchen' && str_contains($speaker[2]['speech'],'Ein') && str_contains($clock[2]['model']['frames'][0]['text'],'Ein'),'Voice Monkey v3 und LaMetric mit aktuellem Zustand');
check(!str_contains(json_encode($m->tile).$m->history,'test-secret'),'Keine Zugangsdaten in Kachel oder Verlauf');
$m->requests=$out=[];
$result=$m->TestRule('[2,3,2]',json_encode($row));
check(count($out)===2 && count($m->requests)===2 && substr_count($result,'angenommen')===4 && !str_starts_with($m->requests[1][2]['speech'],'TEST'),'Kanaltest kombiniert alle Kanäle');
$m->accept=false;
$result=$m->TestRule('[2]',json_encode($row));
check(!str_contains($result,'test-secret') && substr_count($result,'nicht bestätigt')===2 && str_contains($result,'angenommen'),'Getrennte Fehler ohne Antwortdaten');
$m->settings['VoiceURL']='http://example.org/announce';
$m->settings['LaMetricKey']='';
$m->requests=[];
$result=$m->TestRule('[]',json_encode($row));
check(!$m->requests && str_contains($result,'HTTPS') && str_contains($result,'Schlüssel'),'Fehlender Schlüssel und unsichere Sprach-URL blockiert');

$links=[];
$sections=array_slice($form['elements'],3);
array_walk_recursive($sections,function($v,$k) use (&$links){if($k==='onClick' && str_starts_with($v,"echo 'https://")) $links[]=$v;});
check($links===["echo 'https://developer.lametric.com/';","echo 'https://app.voicemonkey.io/speakers';","echo 'https://voicemonkey.io/pricing';","echo 'https://pushover.net/';","echo 'https://pushover.net/apps/build';"],'Herstellerlinks ohne Zugangsdaten');

class SpeakerTest extends OutputTest {
    public array $reply=[];
    protected function sendJSON(string $url,array $headers,array $payload): array {
        $this->requests[]=[$url,$headers,$payload];
        return $this->reply;
    }
}
$m=new SpeakerTest();
$m->settings=$settings;
$m->reply=['success'=>true,'data'=>[
    ['capability'=>'speakers','id'=>'kitchen','name'=>'Küche'],
    ['capability'=>'routines','id'=>'routine','name'=>'Abend'],
    ['capability'=>'speakers','id'=>'office','name'=>'Büro']]];
check(str_contains($m->CheckOutput(true),'Token OK') && count($m->fields['VoiceSpeakers'])===2,'Lautsprecher laden ohne Routinen');
check($m->requests[0][0]==='https://api-v3.voicemonkey.io/devices' && !$m->requests[0][2] && in_array('Authorization: Bearer test-secret',$m->requests[0][1]),'Stille Tokenprüfung über Geräteabfrage');
$rows=$rowsOriginal=$m->fields['VoiceSpeakers'];
check(array_keys($rows[0])===['DeviceID','Speaker'],'Geladene Lautsprecher ohne gespeicherte Testauswahl');
$rows[1]['Selected']=true;
$m->settings['VoiceSpeakers']=json_encode([...$rows,$rows[0]]);
$m->reply=['success'=>true,'data'=>'OK'];
check($m->TestOutput(true,json_encode(['device'=>'office','url'=>$settings['VoiceURL'],'key'=>$settings['VoiceToken']]))==='✅ Voice Monkey – Testansage erfolgreich übermittelt.' && $m->requests[1][2]['device']==='office','Nur markiertes Gerät trotz alter gespeicherter Auswahl');
$m->reply=['success'=>true,'data'=>'PARTIAL','devices'=>[['ok'=>true],['ok'=>false]]];
check(str_contains($m->TestChannel('Speech',json_encode(['Source'=>1,'VoiceTarget1'=>'kitchen','VoiceTarget2'=>'office'])),'1 von 2'),'Unvollständige Ansage beim Kanaltest melden');
$m->reply=['success'=>false];
check(!str_contains($m->CheckOutput(true),'Token OK') && $m->fields['VoiceSpeakers']===$rowsOriginal,'Ungültiger Token überschreibt keine Auswahl');
$m->reply=['model'=>'LM 37X8'];
check(str_contains($m->CheckOutput(false),'Schlüssel OK') && $m->requests[4][0]==='http://clock.local:8080/api/v2/device' && !$m->requests[4][2],'Stille LaMetric-Prüfung');
$m->reply=['success'=>['id'=>'42']];
check(str_contains($m->TestOutput(false),'angenommen') && isset($m->requests[5][2]['model']['frames']),'LaMetric Testanzeige');
$rows[0]['Selected']=$rows[1]['Selected']=false;
$m->settings['VoiceSpeakers']=json_encode($rows);
check(str_contains($m->TestOutput(true),'markieren') && count($m->requests)===6,'Ohne Markierung keine Ansage');
$m->settings['VoiceSpeakers']=json_encode(array_map(fn($i)=>['DeviceID'=>'speaker'.$i,'Selected'=>true],range(1,11)));
check(str_contains($m->TestOutput(true),'markieren') && count($m->requests)===6,'Gespeicherte Häkchen sind keine Testziele');

$channels=$form['elements'][3];
$panel=$channels['items'][3]['items'];
check($channels['caption']==='Nachrichtenkanäle' && !$channels['expanded'] && array_column(array_slice($channels['items'],1),'caption')===['Push','LaMetric','Voice Monkey','E-Mail (SMTP)','SMS','Pushover'],'Sechs gleichwertige Kanäle am Ende des Formulars');
check($channels['items'][1]['items'][0]['name']==='Targets' && !str_contains(json_encode($form),'optional'),'Globale Push-Ziele im Push-Bereich und klare Beschriftungen');
check(!in_array('VoiceToken',array_column($channels['items'][2]['items'],'name')) && !in_array('LaMetricKey',array_column($panel,'name')),'Getrennte Ausgabebereiche');
$list=array_column(array_filter($panel,fn($f)=>($f['name']??'')==='VoiceSpeakers'),null,'name')['VoiceSpeakers'];
$columns=array_column($list['columns'],null,'name');
check($columns['Speaker']['save'] && $columns['DeviceID']['save'],'Lautsprechername und ID bleiben nach Übernehmen erhalten');
$m=new SpeakerTest();
$m->settings=$settings;
$m->reply=['success'=>true,'data'=>[['id'=>'new','name'=>'Bad','capability'=>'speakers']]];
$draft=['url'=>'https://api-v3.voicemonkey.io/announce','key'=>'draft-token','device'=>'new'];
$m->CheckOutput(true,json_encode($draft));
check(array_column($m->fields['VoiceSpeakers'],'DeviceID')===['new'] && in_array('Authorization: Bearer draft-token',$m->requests[0][1]),'Stille Prüfung verwendet ungespeicherte Eingaben');
$m->TestOutput(true,json_encode($draft));
check($m->requests[1][2]['device']==='new' && $m->requests[1][2]['token']==='draft-token' && $m->settings===$settings,'Soforttest nur mit aktueller Auswahl');
$draft['device']='';
check(str_contains($m->TestOutput(true,json_encode($draft)),'markieren') && count($m->requests)===2,'Leere Auswahl spricht nicht auf altem Gerät');
$draft['device']='kitchen,office';
check(str_contains($m->TestOutput(true,json_encode($draft)),'markieren') && count($m->requests)===2,'Keine Mehrfachziele im globalen Test');
$m->reply=['success'=>['id'=>'123']];
$m->TestOutput(false,json_encode(['url'=>'http://new.local:8080','key'=>'draft-key']));
check(str_starts_with($m->requests[2][0],'http://new.local:8080/') && in_array('Authorization: Basic '.base64_encode('dev:draft-key'),$m->requests[2][1]),'LaMetric vor Übernehmen testen');
$m->TestOutput(true);
check(count($m->requests)===3,'Kein Rückgriff auf frühere Testziele');

$draft=['url'=>'https://api-v2.voicemonkey.io/announcement','key'=>'demo','device'=>'demo'];
$before=count($m->requests);
check(str_contains($m->TestOutput(true,json_encode($draft)),'V3-URL') && count($m->requests)===$before,'Nur Voice Monkey V3 senden');

$m=new SpeakerTest();
$m->reply=['model'=>'LM'];
check(str_contains($m->CheckOutput(false,json_encode(['url'=>'192.168.1.50','key'=>'demo'])),'Schlüssel OK') && $m->requests[0][0]==='http://192.168.1.50:8080/api/v2/device','LaMetric-IP mit Standardport');

$m=new OutputTest();
$m->settings=$settings;
$m->settings['VoiceSpeakers']=json_encode([
    ['Speaker'=>'Küche','DeviceID'=>'kitchen','Selected'=>true],
    ['Speaker'=>'Bad','DeviceID'=>'bath','Selected'=>false],
    ['Speaker'=>'Büro','DeviceID'=>'office','Selected'=>false]]);
$editor=array_column(editorFields(json_decode($m->RuleForm(1,'Ein','Manuell','','',false,false,false,true,'["bath"]'),true)),null,'name');
$boxes=array_column($editor['SpeakerChoices']['items'],null,'name');
check($editor['SpeakerChoices']['visible'] && $boxes['Speaker'.bin2hex('bath')]['value'] && !$boxes['Speaker'.bin2hex('office')]['value'],'Lautsprecher als Häkchen direkt im Meldedialog');
token_get_all('<?php '.$boxes['Speaker'.bin2hex('bath')]['onChange'],TOKEN_PARSE);
token_get_all('<?php '.$editor['ToVoiceMonkey']['onChange'],TOKEN_PARSE);
$m->SpeakerChanged('["bath"]');
$m->PushChanged(false,false,false);
check(!$m->fields['SpeakerChoicesVisible'] && $m->fields['VoiceTarget1']==='bath','Lautsprecherfelder ohne Ansage ausblenden');
$rule=['Enabled'=>true,'Source'=>1,'AutoPush'=>false,'ToVoiceMonkey'=>true,'VoiceTarget1'=>'bath'];
$m->TestRule('[]',json_encode($rule));
check($m->requests[0][2]['device']==='bath','Kanaltest nur im Bad trotz globaler Küche');
$rule['VoiceTarget2']='office';
$rule['VoiceTarget3']='bath';
$m->rules=[$rule];
$values[1]=true;
$m->ApplyChanges();
$m->Tick();
check($m->requests[1][2]['device']===['bath','office'] && count($m->tile['groups'][0]['items'])===1,'Automatisch nur an beide gewählte Lautsprecher');
$rule['VoiceTarget1']='';
unset($rule['VoiceTarget2'],$rule['VoiceTarget3']);
check(str_contains($m->TestRule('[]',json_encode($rule)),'in diesem Melder') && count($m->requests)===2,'Keine Testansage über globale Auswahl bei leerem Melder');
$rule['VoiceTarget1']='missing';
check(str_contains($m->TestRule('[]',json_encode($rule)),'nicht verfügbar') && count($m->requests)===2,'Kein Ausweichen auf fremde Räume');

foreach ([false,true] as $pushEnabled) {
    $topFields=json_decode($m->RuleForm(1,'Ein','Manuell','','Warnmeldungen',$pushEnabled),true);
    $names=array_column($topFields,'name');
    check($names[array_search('GroupName',$names,true)+1]==='Priority'
        && (array_column($topFields,null,'name')['Priority']['visible']??true)
        && !in_array('Priority',array_column(array_column($topFields,null,'name')['ChannelPush']['items']??[],'name'),true),
        'Meldungsart direkt unter Gruppe mit Push '.($pushEnabled?'ein':'aus'));
    $switchTest=new InfoCenter();
    $switchTest->PushChanged($pushEnabled);
    check(!array_key_exists('Priority',$switchTest->fields),'Push-Schalter verändert die Meldungsart nicht');
}
check(($editor['Priority']['visible']??true) && !$editor['Sound']['visible'] && $editor['SpeechText']['visible'] && !$editor['DisplayText']['visible'],'Nur Stimme ohne Push-Einstellungen');
$m=new OutputTest();
$m->settings=$settings;
$values[1]=true;
$out=[];
$rule=['Enabled'=>true,'Source'=>1,'Priority'=>'Alarm','AutoPush'=>true,'Title'=>'Push','Body'=>'Nur Handy','VoiceTarget1'=>'kitchen','ToVoiceMonkey'=>true,'ToLaMetric'=>true,
    'SpeechText'=>'Fenster ist {anzeige}.','DisplayText'=>'Status {roh}','DisplaySound'=>'water1','SpeechClear'=>'Wieder zu','Clear'=>'OK'];
$m->rules=[$rule];
$m->ApplyChanges();
$m->Tick();
check($out[0][1]==='Alarm – Push' && $out[0][2]==='Nur Handy' && $m->requests[0][2]['model']['frames'][0]['text']==='Status 1' && $m->requests[1][2]['speech']==='Fenster ist Ein.','Drei getrennte Texte, Priorität nur bei Push');
check($m->requests[0][2]['model']['sound']===['category'=>'notifications','id'=>'water1','repeat'=>1] && !isset($m->requests[1][2]['sound']),'LaMetric-Hinweiston nur auf der Uhr');
$beforeSoundChange=$m->history;
$m->rules[0]['DisplaySound']='alarm13';
$m->ApplyChanges();
$m->Tick();
check($beforeSoundChange===$m->history && count($m->requests)===2,'Tonwechsel löst aktive Meldung nicht erneut aus');
$m->rules[0]['DisplayIcon']='custom';
$m->rules[0]['DisplayIconID']='i123';
$m->rules[0]['DisplayCycles']=3;
$m->ApplyChanges();
$m->Tick();
check($beforeSoundChange===$m->history && count($m->requests)===2,'Iconwechsel löst aktive Meldung nicht erneut aus');
$m->TestRule('[2]',json_encode($rule));
check($m->requests[3][2]['speech']==='Fenster ist Ein.' && $m->requests[2][2]['model']['frames'][0]['text']==='Status 1','Kanaltest mit eigenen Kanaltexten');
check(isset($m->requests[0][2]['model']['frames'][0]['icon']) && $m->requests[0][2]['model']['frames'][0]['icon']===$m->requests[2][2]['model']['frames'][0]['icon'],'Automatisches Icon bei Versand und Test identisch');
$values[1]=false;
$m->Tick();
check(count($m->requests)===5 && $m->requests[4][2]['speech']==='Wieder zu' && $out[2][2]==='OK','Entwarnung pro Ausgabe');

foreach ($form['elements'][0]['columns'] as $col) {
    if (empty($col['width']) || !array_key_exists('add',$col)) throw new Exception('Ungültige Melderspalte '.$col['name']);
}
$names=array_column($form['elements'][0]['columns'],'name');
check(count($names)===count(array_unique($names)),'Melderspalten eindeutig mit Breite und Standardwert');
$m=new InfoCenter();
$out=[];
$m->rules=[['Source'=>202,'Enabled'=>true,'GroupName'=>'Fenster','Op'=>'Ein','Clear'=>'Fenster zu']];
$values[202]=true;
$fixture[202]=['ObjectName'=>'Obergeschoss\\Büro\\Fenster Ankleide\\Status'];
$m->ApplyChanges();
$m->Tick();
check(count($out)===1 && !isset($m->tile['tasks']) && str_contains($m->tile['groups'][0]['summary'],'Fenster Ankleide') && str_contains($m->tile['groups'][0]['summary'],'offen'),'Fenster oben mit Namen und Push ohne Quittierung');
$values[202]=false;
$m->Tick();
check(count($out)===2 && !isset($m->tile['tasks']) && $m->tile['groups'][0]['summary']==='Alle Tür-/Fensterkontakte geschlossen','Fenster schliesst ohne Gruppenzeile');
$m=new InfoCenter();
$m->rules=[];
foreach ([701,702,703] as $id) {
    $samples[$id]=['VariableType'=>1,'VariableUpdated'=>1];
    $values[$id]=10;
    $m->rules[]=['Source'=>$id,'Enabled'=>true,'BatteryMode'=>'Prozent','GroupName'=>'Batterien'];
}
$m->ApplyChanges();
$m->Tick();
check(count($m->tile['groups'][0]['items'])===3,'Drei aktive Batterien');
$values[701]=80;
$m->Tick();
check(count($m->tile['groups'][0]['items'])===2 && $m->tile['groups'][0]['summary']==='Batterien · 2 von 3 aktiv','Entwarnte Batterie verschwindet aus der Gruppe');
check(count($m->tile['groups'][0]['items'])===2,'Je aktiver Batterie eine Zeile');

$m=new OutputTest();
$m->settings=$settings;
$out=[];
$values[1]=true;
$dialog=editorFields(json_decode($m->RuleForm(1,'Ein','Manuell','','Fenster',true,false,true,true),true));
$fields=array_column($dialog,'name');
foreach (['Clear'=>'Push','DisplayClear'=>'Display','SpeechClear'=>'Speech'] as $after=>$channel) {
    $button=$dialog[array_search($after,$fields,true)+1];
    token_get_all('<?php '.$button['onClick'],TOKEN_PARSE);
    check($button['name']==='Test'.$channel && $button['visible'] && isset($button['confirm']),'Test direkt nach '.$after);
}
$draft=json_encode(['Source'=>1,'AutoPush'=>true,'ToLaMetric'=>true,'VoiceTarget1'=>'kitchen','ToVoiceMonkey'=>true,'Body'=>'Handy','SpeechText'=>'Ansage','DisplayText'=>'Uhr']);
$m->TestChannel('Push',$draft);
check(count($out)===1 && $out[0][2]==='Handy' && !$m->requests,'Push-Test isoliert');
$m->TestChannel('Display',$draft);
check(count($out)===1 && count($m->requests)===1 && $m->requests[0][2]['model']['frames'][0]['text']==='Uhr','LaMetric-Test isoliert');
$m->TestChannel('Speech',$draft);
check(count($out)===1 && count($m->requests)===2 && $m->requests[1][2]['speech']==='Ansage' && !$m->tile,'Sprachtest isoliert ohne Aufgabe');
$m->PushChanged(false,true,false);
check(!$m->fields['TestPushVisible'] && $m->fields['TestDisplayVisible'] && !$m->fields['TestSpeechVisible'],'Testbuttons folgen Schaltern');
$displayFields=array_column($dialog,null,'name');
$soundIDs=array_column($displayFields['DisplaySound']['options'],'value');
check($m->fields['DisplaySoundVisible'] && !$editor['DisplaySound']['visible'] && count(array_unique($soundIDs))===49 && $soundIDs[0]==='','LaMetric-Auswahl mit 48 Tönen und stummem Standard');
check(str_contains($displayFields['TestDisplay']['onClick'],'$DisplaySound') && !isset($m->requests[0][2]['model']['sound']),'Kanaltest liest aktuelle Tonauswahl, alte Melder bleiben stumm');
$soundTest=new OutputTest();
$soundTest->settings=$settings;
foreach (['alarm13'=>'alarms','open_door'=>'notifications','wind_short'=>'notifications'] as $tone=>$category) {
    $soundTest->TestChannel('Display',json_encode(['DisplaySound'=>$tone]+json_decode($draft,true)));
    check(end($soundTest->requests)[2]['model']['sound']===['category'=>$category,'id'=>$tone,'repeat'=>1],'LaMetric-Kanaltest mit '.$tone);
}
$soundTest->rules=[['Source'=>1,'Enabled'=>true,'Op'=>'Ein','AutoPush'=>false,'ToLaMetric'=>true,'DisplaySound'=>'alarm1','DisplayClear'=>'Entwarnung']];
$soundTest->ApplyChanges();
$soundTest->Tick();
$values[1]=false;
$soundTest->Tick();
$values[1]=true;
check(count($soundTest->requests)===5 && !isset(end($soundTest->requests)[2]['model']['sound']),'Entwarnung ohne erneuten Alarmton');
$cycleTest=new OutputTest();
$cycleTest->settings=$settings;
foreach ([1,2,3,5,10,0] as $cycles) {
    $cycleTest->TestChannel('Display',json_encode(['DisplayCycles'=>$cycles,'DisplaySound'=>'water1']+json_decode($draft,true)));
    $model=end($cycleTest->requests)[2]['model'];
    check(($model['cycles']??1)===$cycles && $model['sound']['repeat']===1,'Durchläufe unabhängig vom Ton '.$cycles);
}
$cycleTest->rules=[['Source'=>1,'Enabled'=>true,'Op'=>'Ein','AutoPush'=>false,'ToLaMetric'=>true,'DisplayCycles'=>3]];
$cycleTest->ApplyChanges();
$cycleTest->Tick();
check(end($cycleTest->requests)[2]['model']['cycles']===3,'Durchläufe im automatischen Versand');
$iconModule=new OutputTest();
$iconModule->settings=$settings;
$icons=array_column($displayFields['DisplayIcon']['options'],'caption','value');
check(count($icons)===15 && $icons['auto']==='Automatisch · Fenster' && !$displayFields['DisplayIconID']['visible'] && !$displayFields['IconGallery']['visible'],'Icon-Auswahl mit Gruppenvorschlag');
$iconRow=['Source'=>1,'ToLaMetric'=>true,'GroupName'=>'Intervallmeldungen','DeviceLabel'=>'Solarleistung','DisplayIcon'=>'water'];
$iconModule->UpdatePreview(json_encode(['_field'=>'GroupName']+$iconRow));
check($iconModule->fields['DisplayIconOptions'][0]['caption']==='Automatisch · Sonne' && $iconModule->fields['DisplayIcon']===json_encode($iconModule->fields['DisplayIconOptions']),'Gruppenwechsel aktualisiert nur den Icon-Vorschlag');
$iconModule->UpdatePreview(json_encode(['_field'=>'DisplayIcon','DisplayIcon'=>'custom']+$iconRow));
check($iconModule->fields['DisplayIconIDVisible'] && $iconModule->fields['IconGalleryVisible'],'Eigene ID und Galerie nur bei Bedarf');
$getIcon=static function(array $row) use($iconModule,$iconRow) {
    $iconModule->TestChannel('Display',json_encode($row+$iconRow));
    return end($iconModule->requests)[2]['model']['frames'][0]['icon']??'';
};
foreach (['123'=>'i123','i54'=>'i54','a456'=>'a456'] as $id=>$expected) {
    check($getIcon(['DisplayIcon'=>'custom','DisplayIconID'=>(string)$id])===$expected,'Eigene Icon-ID '.$id);
}
$before=count($iconModule->requests);
$error=$iconModule->TestChannel('Display',json_encode(['DisplayIcon'=>'custom','DisplayIconID'=>'https://example.org/']+$iconRow));
check(count($iconModule->requests)===$before && str_contains($error,'Icon-ID'),'Falsche ID vor Versand abweisen');
check($getIcon(['DisplayIcon'=>'none'])==='','Ohne Icon sendet nur Text');
foreach (array_diff(array_keys($icons),['none','auto','custom']) as $name) {
    $png=$getIcon(['DisplayIcon'=>$name]);
    check(str_starts_with($png,'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAgAAAAI'),'8x8-PNG für '.$name);
}
foreach (['Batterien'=>'battery','Sensoren'=>'water','Warnmeldungen'=>'warning','Fertigmelder'=>'done','Intervallmeldungen'=>'solar','Tür-/Fensterkontakte'=>'window'] as $group=>$key) {
    check($getIcon(['DisplayIcon'=>'auto','GroupName'=>$group,'SensorKind'=>$group==='Warnmeldungen'?'Messwert':'Wasser'])===$getIcon(['DisplayIcon'=>$key]),'Automatisches Icon für '.$group);
}

$m=new OutputTest();
$m->settings=$settings;
$out=[];
$values[202]=true;
$previewRow=['Source'=>202,'Op'=>'Ein','AutoPush'=>true,'ToLaMetric'=>true,'ToVoiceMonkey'=>true,
    'Title'=>'Kontakt','Body'=>'{name} ist {wert}','Priority'=>'Warnung','DisplayText'=>'Anzeige {roh}',
    'SpeechText'=>'{titel}. {nachricht}','SpeechClear'=>'Wieder geschlossen'];
$draft=json_encode($previewRow);
$editor=array_column(editorFields(json_decode($m->RuleEditor($draft),true)),null,'name');
check($editor['PreviewDisplayRow']['type']==='RowLayout' && array_column($editor['PreviewDisplayRow']['items'],'name')===['DisplayPreviewImage','PreviewDisplay'] && $editor['DisplayPreviewImage']['visible'],'Live-Vorschau mit Bild neben dem Text');
check($editor['DisplayPreviewImage']['image']===$getIcon(['DisplayIcon'=>'info']) && str_contains($editor['DisplayIconID']['onChange'],'PZST_UpdatePreview'),'Dasselbe Symbol wie auf der Uhr und Live-Änderung der ID');
check($editor['DisplayCycles']['visible'] && str_contains($editor['TestDisplay']['onClick'],'$DisplayCycles'),'Durchläufe im Dialog und im Test');
$gallery=new class extends OutputTest {
    public array $urls=[];
    public string $picture='';
    protected function readGalleryImage(string $url): string {
        $this->urls[]=$url;
        return $this->picture;
    }
};
$gallery->settings=$settings;
$gallery->picture=base64_decode(explode(',',$editor['DisplayPreviewImage']['image'])[1]);
$customPreview=['DisplayIcon'=>'custom','DisplayIconID'=>'i34']+$previewRow;
$gallery->UpdatePreview(json_encode($customPreview));
$gallery->UpdatePreview(json_encode(['DisplayText'=>'Neu']+$customPreview));
check($gallery->urls===['https://developer.lametric.com/content/apps/icon_thumbs/34.png'] && $gallery->fields['DisplayPreviewImageData']===$editor['DisplayPreviewImage']['image'] && str_contains($gallery->fields['PreviewDisplay'],'Neu'),'Galeriebild nur einmal laden und Text aktualisieren');
$gallery->picture='';
$gallery->UpdatePreview(json_encode(['DisplayIconID'=>'a2867']+$customPreview));
check(str_ends_with(end($gallery->urls),'2867.gif') && !$gallery->fields['DisplayPreviewImageVisible'] && str_contains($gallery->fields['PreviewDisplay'],'a2867') && str_contains($gallery->fields['PreviewDisplay'],'Anzeige 1'),'Unerreichbare Galerie blendet altes Icon aus und behält den Text');
$gallery->UpdatePreview(json_encode(['DisplayIcon'=>'none']+$customPreview));
check(!$gallery->fields['DisplayPreviewImageVisible'] && count($gallery->urls)===2 && !$gallery->requests,'Ohne Icon keine Galerieabfrage und kein Versand');
$gallery->UpdatePreview(json_encode(['DisplayIcon'=>'water']+$customPreview));
check($gallery->fields['DisplayPreviewImageVisible'] && $gallery->fields['DisplayPreviewImageData']===$getIcon(['DisplayIcon'=>'water']),'Iconwechsel aktualisiert Vorschau');
foreach (['Push','Display','Speech'] as $ch) {
    $panel=$editor['Placeholders'.$ch];
    $example=$panel['items'][0]['caption'];
    check($editor['Preview'.$ch]['visible'] && !$panel['expanded'] && str_contains($example,'{name} → Tür') && str_contains($example,'{wert} → Offen'),'Aufklappbare Platzhalter '.$ch);
}
foreach (['Source','Title','Body','Clear','DisplayText','SpeechText','SpeechClear','ToVoiceMonkey'] as $field) {
    token_get_all('<?php '.$editor[$field]['onChange'],TOKEN_PARSE);
    if (!str_contains($editor[$field]['onChange'],'PZST_UpdatePreview')) throw new Exception($field);
}
check(str_contains($editor['PreviewPush']['caption'],'Warnung – Kontakt') && str_contains($editor['PreviewDisplay']['caption'],'Anzeige 1') && str_contains($editor['PreviewSpeech']['caption'],'Kontakt. Tür ist Offen'),'Vorschauen mit aktuellen Kanaltexten');
check(str_contains($example,'{titel} → Kontakt') && str_contains($example,'{nachricht} → Tür ist Offen'),'Ansage zeigt aufgelöste Push-Platzhalter');
$previewRow['SpeechText']='Aktuell {anzeige}';
$values[202]=false;
$m->UpdatePreview(json_encode($previewRow));
check(str_contains($m->fields['PreviewSpeech'],'Aktuell Geschlossen') && $m->fields['ClearPreviewSpeechVisible'],'Aktualisierung nach Bearbeitung');
check(!$out && !$m->requests && !$m->tile && $m->history==='{}','Vorschau ohne Versand und Statusänderung');
$m->UpdatePreview('{}');
check(str_contains($m->fields['PreviewPush'],'Variable auswählen'),'Leere Vorschau ohne gültige Variable');

function PZST_RuleEditor(int $instance, string $json): string {
    if (func_num_args() !== 2 || $instance !== 32997) throw new Exception('Falsche Parameterzahl');
    return $GLOBALS['editorModule']->RuleEditor($json);
}
$editorModule=new OutputTest();
$editorModule->settings=$settings;
$editorModule->settings['VoiceSpeakers']=json_encode([['DeviceID'=>'office','Speaker'=>'Büro','Selected'=>true]]);
$script=json_decode($editorModule->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR)['elements'][0]['form'];
$open=static function ($Rules) use ($script) {
    $id=32997;
    return array_column(editorFields(eval($script)),null,'name');
};
$newRow=$open([]);
check(isset($newRow['Source']) && str_contains($newRow['PreviewPush']['caption'],'Variable auswählen'),'Generierter Formularaufruf für neuen Melder');
$values[202]=true;
$current=$open(['Source'=>202,'Op'=>'Status 1','Limit'=>'1','GroupName'=>'Fenster','AutoPush'=>true,'ToVoiceMonkey'=>true,'VoiceTarget1'=>'office','SpeechText'=>'Büro {wert}']);
check(str_contains($current['PreviewSpeech']['caption'],'Büro Offen') && $current['SpeakerChoices']['items'][0]['value'],'Generierter Formularaufruf mit Fenster, Vorschau und Lautsprecher');
check((new ReflectionMethod(InfoCenter::class,'RuleForm'))->getNumberOfParameters()===10 && (new ReflectionMethod(InfoCenter::class,'RuleEditor'))->getNumberOfParameters()===1,'Symcon-Signaturen für alten und neuen Dialog');

$m=new OutputTest();
$m->settings=$settings;
$m->targets=[['VisuID'=>2]];
$out=[];
$fixture[701]=['ObjectName'=>'Küche\Geschirrspüler\Programmstatus'];
$samples[701]=$samples[201];
$fixture[702]=['ObjectName'=>'Keller\Tumbler\Läuft'];
$samples[702]=['VariableType'=>0];
$fixture[703]=['ObjectName'=>'Keller\Waschmaschine\Energieverbrauch'];
$samples[703]=['VariableType'=>2,'VariablePresentation'=>['SUFFIX'=>' kWh']];
$fixture[704]=['ObjectName'=>'Garage\Wallbox\Ladeleistung'];
$samples[704]=['VariableType'=>2,'VariablePresentation'=>['SUFFIX'=>' kW']];
$m->Suggest('[]',0,'[700,701,702,703,704]');
$found=array_column($m->fields['Rules'],null,'Source');
check($found[700]['GroupName']==='Fertigmelder' && $found[700]['Op']==='<=' && $found[700]['Limit']==='5' && !in_array(false,array_column($found,'Enabled'),true),'Mehrfachauswahl übernimmt alle Fertigmelder aktiv');
check($found[701]['State']==='Status 3' && $found[702]['State']==='Aus','Status und Laufvariable');
check(!isset($found[703]) && $found[704]['Limit']==='0.005','Keine Energiesumme und Umrechnung kW');
$values[700]=0;
$m->rules=[['Enabled'=>true,'ToLaMetric'=>true,'VoiceTarget1'=>'kitchen','ToVoiceMonkey'=>true]+$found[700]];
$m->ApplyChanges();
foreach ([100,2,400,1] as $values[700]) $m->Tick();
$hist=json_decode($m->history,true);
$end=time()-130;
foreach ($hist as &$entry) {
    $entry['started']=$end-6120;
    $entry['belowSince']=$end;
}
unset($entry);
$m->history=json_encode($hist);
$m->ApplyChanges();
$m->Tick();
$m->Tick();
check(count($out)===1 && str_contains($out[0][2],date('H:i',$end-6120).'–'.date('H:i',$end)) && str_contains($out[0][2],'1:42:00'),'Start, Ende und Laufzeit ohne Bestätigungszeit');
check($m->requests[0][2]['model']['frames'][0]['text']==='Waschmaschine fertig' && $m->requests[1][2]['speech']==='Die Waschmaschine ist fertig. Das Programm hat eine Stunde und 42 Minuten gedauert.','Kurze Anzeige und gesprochene Dauer');
check(str_contains($m->tile['groups'][0]['items'][0]['value'],'1:42:00'),'Laufzeit in der Kachel');
$values[701]=0;
$m->rules=[['Enabled'=>true]+$found[701]];
$m->ApplyChanges();
foreach ([0,3] as $values[701]) $m->Tick();
check(count($out)===1,'Bereit ohne Lauf ergibt keine Fertigmeldung');
foreach ([2,3] as $values[701]) $m->Tick();
check(count($out)===2,'Programmstatus läuft und fertig');
$fixture[202]=['ObjectName'=>'Obergeschoss\Büro\Fenster Ankleide\Status'];
$values[202]=true;
$row=['Source'=>202,'GroupName'=>'Fenster','Op'=>'Ein','ToVoiceMonkey'=>true,'ToLaMetric'=>true];
$preview=fn($r)=>array_column(editorFields(json_decode($m->RuleEditor(json_encode($r)),true)),null,'name');
$editor=$preview($row);
check(str_contains($editor['PreviewPush']['caption'],'Fenster Ankleide geöffnet') && str_contains($editor['PreviewSpeech']['caption'],'Das Fenster in der Ankleide wurde geöffnet.'),'Fenster mit natürlicher Ansage');
$editor=$preview(['DeviceLabel'=>'Mein Fenster','Body'=>'{gerät} {raum} {etage}','SpeechText'=>'Stimme {zustand}','DisplayText'=>'Uhr {wert}']+$row);
check(str_contains($editor['PreviewPush']['caption'],'Mein Fenster Büro Obergeschoss') && str_contains($editor['PreviewSpeech']['caption'],'Stimme geöffnet') && str_contains($editor['PreviewDisplay']['caption'],'Uhr Offen'),'Drei frei editierte Vorlagen und eigener Gerätename');
$editor=$preview(['DeviceLabel'=>'Wassersensor Keller','GroupName'=>'Wassersensoren']+$row);
check(str_contains($editor['PreviewPush']['caption'],'Wassersensor Keller hat Wasser erkannt'),'Wassermeldung');

function PZST_UpdatePreview(int $id, string $row): void {
    $GLOBALS['editorModule']->UpdatePreview($row);
}
$runEditor=static function ($script,$edits) {
    $id=32997;
    extract($edits,EXTR_SKIP);
    ob_start();
    eval($script);
    return ob_get_clean();
};
$dialog=$open($row+['Title'=>'Eigener Titel','AutoPush'=>true]);
foreach (['Body'=>'Push','DisplayText'=>'Display','SpeechText'=>'Speech'] as $key=>$channel) {
    $edited=[$key=>"Heute ist's {wert}"];
    $runEditor($dialog[$key]['onChange'],$edited);
    check(str_contains($editorModule->fields['Preview'.$channel],"Heute ist's Offen"),'Dialog mit Teiländerung '.$channel);
    check(!isset($dialog['Refresh'.$channel]),'Automatische Vorschau ohne Schaltfläche '.$channel);
}
$templates=['Body'=>['Push','{meldung}'],'DisplayText'=>['Display','{kurztext}'],'SpeechText'=>['Speech','{ansage}'],'MailText'=>['Mail','{meldung}'],'SMSText'=>['SMS','{kurztext}'],'PushoverText'=>['Pushover','{meldung}']];
$allChannels=['ToPushover'=>true,'AutoPush'=>true,'ToMail'=>true,'ToSMS'=>true]+$row;
$standard=$open($allChannels);
foreach ($templates as $key=>[$channel,$template]) {
    $custom=$open([$key=>'Eigener Text']+$allChannels);
    $runEditor($custom[$key]['onChange'],[$key=>'']);
    check($editorModule->fields[$key]===$template && $editorModule->fields['Preview'.$channel]===$standard['Preview'.$channel]['caption'],'Löschen stellt Vorlage und formatierten Text wieder her '.$channel);
    $runEditor($custom[$key]['onChange'],[$key=>'   ']);
    check($editorModule->fields['Preview'.$channel]===$standard['Preview'.$channel]['caption'],'Nur Leerzeichen verwenden Standard '.$channel);
}
$runEditor($standard['Clear']['onChange'],['Clear'=>'']);
check(!$editorModule->fields['ClearPreviewPushVisible'],'Leere Entwarnung bleibt deaktiviert');
$blank=new OutputTest();
$blank->settings=$settings;
$blank->rules=[['Enabled'=>true,'AutoPush'=>false,'ToVoiceMonkey'=>false,'DisplayText'=>'','Body'=>'','Clear'=>'','MailText'=>'Eigene Mail']+$row];
$restored=json_decode($blank->GetConfigurationForm(),true)['elements'][0]['values'][0];
check($restored['DisplayText']==='{kurztext}' && $restored['Body']==='{meldung}' && $restored['Clear']==='' && $restored['MailText']==='Eigene Mail' && str_contains($restored['MessagePreview'],'Ankleide'),'Melderliste mit formatiertem Standard und unveränderten anderen Texten');
$blank->TestChannel('Display',json_encode($blank->rules[0]));
check($blank->requests[0][2]['model']['frames'][0]['text']===$restored['MessagePreview'],'Kanaltest mit leerem Feld entspricht Melderliste');
$values[202]=false;
$blank->TestChannel('Display',json_encode($blank->rules[0]));
check($blank->requests[1][2]['model']['frames'][0]['text']!==$restored['MessagePreview'],'Wertänderung nach dem Zurücksetzen bleibt dynamisch');
$values[202]=true;
check(!$editorModule->requests && !$editorModule->tile && $editorModule->history==='{}','Dialogvorschau ohne Versand oder Zustandsänderung');
$config=$editorModule->GetConfigurationForm();
preg_match_all('/PZST_Search\([^;]+;/',$config,$calls);
check(count($calls[0])===11 && !array_filter($calls[0],fn($call)=>substr_count($call,',')!==6),'Alle Suchaktionen mit sieben Symcon-Argumenten');

$speakerBox=$current['SpeakerChoices']['items'][0];
check($speakerBox['type']==='CheckBox' && $speakerBox['caption']==='Büro','Direkte Lautsprecherauswahl ohne Standardhinweis');

function PZST_RefreshLimits(int $id,string $rows,string $inputs): void {
    $GLOBALS['editorModule']->RefreshLimits($rows,$inputs);
}
function PZST_RefreshMessages(int $id,string $rows): void {
    $GLOBALS['editorModule']->RefreshMessages($rows);
}
$editorModule->rules=[
    ['Source'=>202,'Body'=>'Kontakt {gerät} · {wert}','GroupName'=>'Fenster','Op'=>'Ein'],
    ['Source'=>202,'AutoPush'=>false,'ToLaMetric'=>true,'DisplayText'=>'Anzeige {wert}'],
    ['Source'=>202,'AutoPush'=>false,'ToVoiceMonkey'=>true,'SpeechText'=>'Ansage {wert}']
];
$table=json_decode($editorModule->GetConfigurationForm(),true)['elements'][0];
$cols=array_column($table['columns'],null,'name');
check($cols['Enabled']['add']===true,'Manuell hinzugefügte Melder sind standardmässig aktiv');
$visibleWidths=array_column(array_filter($cols,static fn($col)=>$col['visible']??true),'width','name');
check(array_keys($visibleWidths,'auto',true)===['MessagePreview'] && (int)$visibleWidths['Source']>=280 && array_sum(array_map('intval',$visibleWidths))<=1300,'Nur die Nachricht nutzt den Restplatz, Variable bleibt breit');
check(!$cols['Limit']['visible'] && !$cols['LimitPreview']['save'] && $cols['LimitPreview']['caption']==='Grenzwert','Berechneter Grenzwert ohne Überschreiben des Originals');
$batTest=new OutputTest();
$batTest->limits['LowPercent']=15;
$batTest->volts['VoltLithiumLow']=2.35;
$batTest->rules=[];
foreach (['Prozent','Matter 0–200','Volt','Manuell','Batteriestufen','Volt'] as $mode) {
    $batTest->rules[]=['Source'=>102,'GroupName'=>'Batterien','BatteryMode'=>$mode,'Limit'=>'20','CellType'=>'Lithium','Op'=>'<'];
}
$batTest->rules[5]['CellType']='Unknown';
$voltCondition=new ReflectionMethod(InfoCenter::class,'condition');
foreach (['Unknown','','V99',null] as $cellType) {
    $draftVolt=$batTest->rules[5];
    if ($cellType===null) unset($draftVolt['CellType']);
    else $draftVolt['CellType']=$cellType;
    check($voltCondition->invoke($batTest,$draftVolt,2.1)===null,'Volt ohne gültige Nennspannung überspringen · '.var_export($cellType,true));
}
check($voltCondition->invoke($batTest,$batTest->rules[2],2.32)===[true,false]
    && $voltCondition->invoke($batTest,$batTest->rules[2],2.1)===[true,true]
    && $voltCondition->invoke($batTest,$batTest->rules[2],2.35)===[false,false],'Volt nach Typauswahl mit konfigurierten Grenzen auswerten');
$voltPreview=(new ReflectionMethod(InfoCenter::class,'previewData'))->invoke($batTest,$batTest->rules[5]);
check(($voltPreview['PreviewPush']??'')==='Bitte Gesamt-Nennspannung auswählen'
    && count(array_unique($voltPreview))===1,'Volt-Vorschau fordert für alle Kanäle die Nennspannung an');
$batForm=json_decode($batTest->GetConfigurationForm(),true);
$batRows=$batForm['elements'][0]['values'];
check(array_column($batRows,'LimitPreview')===['15 %','15 %','2,35 V','20','20',''],'Globale Grenzen für bestehende Melder und unveränderte eigene Werte');
check(array_unique(array_column($batRows,'Limit'))===['20'],'Gespeicherte Vergleichswerte bleiben erhalten');
$batInputs=$batForm['elements'][2]['items'];
$runEditor($batInputs[2]['items'][1]['onChange'],['Rules'=>$batRows,'LowPercent'=>12,'VoltLithiumLow'=>2.35]);
check($editorModule->fields['Rules']==='12 %','Prozentgrenze vor dem Speichern aktualisieren');
$runEditor($batInputs[5]['items'][1]['onChange'],['Rules'=>$batRows,'LowPercent'=>15,'VoltLithiumLow'=>2.4]);
check($editorModule->fields['Rules']==='2,4 V','Spannungsgrenze vor dem Speichern aktualisieren');
check(!$cols['Body']['visible'] && !$cols['MessagePreview']['save'] && $cols['MessagePreview']['width']==='auto','Breite Nachrichtenspalte ohne gespeicherte Vorschau');
check(array_column($table['values'],'MessagePreview')===['Kontakt Fenster Ankleide · Offen','Anzeige Offen','Ansage Offen'],'Aufgelöste Vorschau pro Kanal in der Liste');
check($table['values'][0]['Body']==='Kontakt {gerät} · {wert}','Originalvorlage bleibt editierbar');
check(!$cols['AutoPush']['visible'] && !$cols['ChannelPreview']['save'] && array_column($table['values'],'ChannelPreview')===['Push','LaMetric','Voice Monkey'],'Nachrichtenkanäle je Melder statt einzelner Push-Spalte');
$channelTest=new OutputTest();
$channelTest->rules=[
    ['Source'=>202,'AutoPush'=>false,'GroupName'=>'Tür-/Fensterkontakte'],
    ['Source'=>202,'AutoPush'=>false,'ToMail'=>true],
    ['Source'=>202,'AutoPush'=>true,'ToMail'=>true,'ToLaMetric'=>true,'ToVoiceMonkey'=>true],
    ['Source'=>202,'AutoPush'=>false]
];
$displayRows=json_decode($channelTest->GetConfigurationForm(),true)['elements'][0]['values'];
check(array_column($displayRows,'ChannelPreview')===['Nur Kachel','E-Mail','Push · LaMetric · Voice Monkey · E-Mail','Keine Ausgabe'],'Kanalkombinationen und reine Kachelanzeige unterscheiden');
$channelWidth=static fn($module)=>array_column(json_decode($module->GetConfigurationForm(),true)['elements'][0]['columns'],'width','name')['ChannelPreview'];
check($channelWidth($channelTest)==='305px','Platz für vier Kanäle');
$channelTest->rules[2]['ToSMS']=true;
check($channelWidth($channelTest)==='350px','Platz für fünf Kanäle');
$channelTest->rules[2]['ToSMS']=$channelTest->rules[2]['ToMail']=false;
check($channelWidth($channelTest)==='240px','Schmalere Kanalspalte bei drei Kanälen');
$channelRows=$table['values'];
$channelRows[0]['ToMail']=true;
$runEditor($table['onEdit'],['Rules'=>$channelRows]);
check($editorModule->fields['Rules']==='Push · E-Mail','Zusätzlicher Kanal aktualisiert die Liste auch bei gleichem Text');
foreach (['onAdd','onEdit'] as $event) {
    $customRows=$table['values'];
    $customRows[0]['GroupName']='Eigene Gruppe';
    $customRows[0]['CustomGroup']=' Gartenventile ';
    $runEditor($table[$event],['Rules'=>$customRows]);
    check($editorModule->fields['Rules']==='Gartenventile','Gruppenname aktualisiert sich direkt bei '.$event);
}
foreach (['onAdd','onEdit'] as $event) {
    $editedRows=$table['values'];
    $editedRows[1]['DisplayText']='Neu '.$event.' {wert}';
    $runEditor($table[$event],['Rules'=>$editedRows]);
    check($editorModule->fields['Rules']==='Neu '.$event.' Offen','Vorschau ohne offene Suche bei '.$event);
}
$values[202]=false;
$newTable=json_decode($editorModule->GetConfigurationForm(),true)['elements'][0];
check(str_contains($newTable['values'][0]['MessagePreview'],'Geschlossen'),'Neue Messwerte beim Öffnen der Liste');
check(!$editorModule->requests && !$editorModule->tile && $editorModule->history==='{}','Tabellenvorschau sendet nichts');

$batteryDevices=[901=>[911,912,913],902=>[921,922],903=>[931],904=>[941,942,943]];
foreach ($batteryDevices as $parent=>$children) {
    foreach ($children as $k=>$id) {
        $ident=['OPERATING_VOLTAGE','BATTERY_PERCENT','LOW_BAT'][$k];
        $samples[$id]=['VariableType'=>[2,1,0][$k],'VariableUpdated'=>1,'VariablePresentation'=>['SUFFIX'=>['V','%',''][$k]]];
        $values[$id]=[2.3,44,false][$k];
        $fixture[$id]=['ObjectName'=>$ident,'ObjectIdent'=>$ident,'ParentID'=>$parent];
    }
}
$samples[943]['VariableUpdated']=0;
$m=new InfoCenter();
$m->Suggest('[]',0);
$ids=array_map('intval',array_column($m->fields['Suggestions'],'ID'));
check(array_values(array_intersect([911,912,913,921,922,931,941,942,943],$ids))===[913,922,931,942],'Je Gerät LOW_BAT vor Prozent vor Volt, uninitialisierten Status auslassen');
$m->Suggest('[]',913);
check($m->fields['Rules'][0]['State']==='Ein' && $m->fields['Rules'][0]['AutoPush'],'LOW_BAT true als Warnung vorschlagen');
$existing=['Enabled'=>true,'Source'=>911,'BatteryMode'=>'Volt','CellType'=>'V3','GroupName'=>'Batterien','Title'=>'Batterie','Priority'=>'Warnung','Op'=>'<','Limit'=>'2.58','Body'=>'Eigener Text {zustand}','VoiceTarget1'=>'office','SpeechText'=>'Meine Ansage'];
$m->rules=[$existing,['Source'=>921,'Enabled'=>false]+$existing,['Source'=>931]+$existing];
$formRows=json_decode($m->GetConfigurationForm(),true)['elements'][0]['values'];
check(array_column($formRows,'Source')===[911,921,931] && !$formRows[1]['Enabled'] && $formRows[1]['BatteryMode']==='Volt','Bestehende Quellen und Vergleich unverändert');
check($formRows[0]['Body']===$existing['Body'] && $formRows[0]['VoiceTarget1']==='office' && $formRows[0]['SpeechText']==='Meine Ansage','Kanaltexte und Lautsprecher erhalten');
$m->Suggest(json_encode($formRows),0);
check(!array_intersect([911,912,913,921,922,931],array_column($m->fields['Suggestions'],'ID')),'Keine weiteren Quellen für bereits überwachte Geräte vorschlagen');
$m->rules=[$existing];
$m->ApplyChanges();
check(isset($m->watch[911]) && !isset($m->watch[913]),'Bestehende Melder behalten ihre Quelle zur Laufzeit');
$m=new InfoCenter();
$m->Suggest('[]',913);
$m->rules=[['Enabled'=>true,'Body'=>'Eigener Text {zustand}']+$m->fields['Rules'][0]];
$out=[];
$m->ApplyChanges();
$m->Tick();
check(isset($m->watch[913]) && !isset($m->watch[911]) && !$out && !$m->tile['groups'][0]['items'],'Neue Suche wählt LOW_BAT');
$values[913]=true;
$m->Tick();
$m->Tick();
check(count($out)===1 && $out[0][1]==='Warnung – Batterie wechseln' && $out[0][2]==='Eigener Text Batterie wechseln','LOW_BAT meldet genau einmal');
$m->rules[0]['Enabled']=true;
$m->ApplyChanges();
$m->Tick();
check(count($out)===1,'Keine doppelte Warnung beim Speichern des umgestellten Melders');
$values[913]=false;
$m->Tick();
check(!isset($m->tile['tasks']) && !$m->tile['groups'][0]['items'],'LOW_BAT OK entfernt die Warnung ohne Quittieren');

$m=new InfoCenter();
$out=[];
$values[913]=false;
$samples[913]['VariableUpdated']=0;
$values[912]=4;
$m->Suggest('[]',912);
$m->rules=[['Enabled'=>true]+$m->fields['Rules'][0]];
$m->ApplyChanges();
$m->Tick();
check(isset($m->watch[912]) && count($out)===1 && $out[0][1]==='Alarm – Batterie leer','Prozent statt Volt mit aktiver Leerwarnung');
$samples[913]['VariableUpdated']=1;
$m->ApplyChanges();
$m->Tick();
check(isset($m->watch[912]) && count($out)===1,'Später verfügbarer Status ersetzt keinen gespeicherten Melder');
$m->rules=[['BatteryMode'=>'Manuell']+$existing];
check(json_decode($m->GetConfigurationForm(),true)['elements'][0]['values'][0]['Source']===911,'Manueller Vergleichsmelder unverändert');
$batteryDevices[901][]=914;
$samples[914]=$samples[913];
$values[914]=false;
$fixture[914]=['ObjectName'=>'LOWBAT','ObjectIdent'=>'LOWBAT','ParentID'=>901];
$m->rules=[$existing];
check(json_decode($m->GetConfigurationForm(),true)['elements'][0]['values'][0]['Source']===911,'Mehrdeutige Geräteinstanz nicht automatisch umstellen');

function PZST_Search(int $id,string $rows,int $selection,string $picked,bool $ignore,bool $extended,string $shown): void {
    $GLOBALS['smart']->Search($rows,$selection,$picked,$ignore,$extended,$shown);
}
$smart=new InfoCenter();
$smart->terms=['WindowNames'=>'Dachluke','ApplianceNames'=>'WM'];
$fixture[1001]=['ObjectName'=>'Dachluke\Kontakt','ObjectIdent'=>'CONTACT'];
$fixture[1002]=['ObjectName'=>'Dachluke\Signalstärke','ObjectIdent'=>'RSSI'];
$fixture[1003]=['ObjectName'=>'WM\Power','ParentID'=>1000];
$fixture[1004]=['ObjectName'=>'WM\Status','ParentID'=>1000];
$fixture[1005]=['ObjectName'=>'Lager\WM\Power'];
$batteryDevices[1000]=[1003,1004];
$samples[1001]=$samples[1002]=['VariableType'=>0];
$samples[1003]=$samples[1005]=['VariableType'=>2,'VariablePresentation'=>['SUFFIX'=>' W']];
$samples[1004]=['VariableType'=>1,'VariableProfile'=>'Program'];
$panel=json_decode($smart->GetConfigurationForm(),true)['elements'][1]['items'];
$panelMap=array_column($panel,null,'name');
$runEditor($panel[1]['onClick'],['Rules'=>[],'ExtendedSearch'=>false]);
$smartList=array_column($smart->fields['Suggestions'],null,'ID');
check(isset($smartList[1001],$smartList[1004],$smartList[1005]) && !isset($smartList[1002]) && !isset($smartList[1003]),'Eigene Namen, Programmstatus vor Leistung und keine Funkstärke');
check($smartList[301]['GroupLabel']==='Tür-/Fensterkontakte' && $smartList[306]['GroupLabel']==='Tür-/Fensterkontakte' && isset($smartList[202]),'Fenster, Türen und Zustände ohne festen Gerätenamen erkennen');
check(isset($smartList[302],$smartList[303]) && !isset($smartList[304]) && !isset($smartList[104]),'Standardansicht enthält nur eindeutige Melder');
$runEditor($panelMap['ExtendedSearch']['onChange'],['Rules'=>[],'ExtendedSearch'=>true]);
check(in_array(304,array_column($smart->fields['Suggestions'],'ID')),'Erweiterte Suche zeigt auch Sammelstatus');
for ($i=2000;$i<2100;$i++) {
    $samples[$i]=$samples[301];
    $fixture[$i]=['ObjectName'=>'Fenster '.$i,'ObjectIdent'=>'STATE'];
}
$runEditor($panel[1]['onClick'],['Rules'=>[],'ExtendedSearch'=>false]);
$page=$smart->fields['Suggestions'];
check(count($page)===20 && $smart->fields['MoreSuggestionsVisible'],'Auch bei hundert Kontakten nur 20 Vorschläge');
check(count(array_unique(array_column($page,'GroupLabel')))===4,'Alle vier Gruppen trotz hundert Fenster auf der ersten Seite');
$page[4]['Picked']=true;
$runEditor($panelMap['MoreSuggestions']['onClick'],['Rules'=>[],'Suggestions'=>$page,'ExtendedSearch'=>false]);
$more=$smart->fields['Suggestions'];
check(count($more)===40 && array_column($more,null,'ID')[$page[4]['ID']]['Picked'],'Weitere 20 unter Beibehaltung der Auswahl');
$runEditor($panel[3]['items'][0]['onClick'],['Rules'=>[],'Suggestions'=>$more,'ExtendedSearch'=>false]);
check(count($smart->fields['Rules'])===1 && $smart->fields['Rules'][0]['Source']==$page[4]['ID'],'Nachladen übernimmt nur die Auswahl');

$editorModule=new OutputTest();
$editorModule->settings=$settings;
$baseRow=['Source'=>700,'Op'=>'<=','Limit'=>'5','GroupName'=>'Fertigmelder','Body'=>'Push {wert}','DisplayText'=>'Uhr {wert}','SpeechText'=>'Stimme {wert}','ToLaMetric'=>true,'ToVoiceMonkey'=>true];
$d=$open($baseRow);
check(array_column($d['GroupName']['options'],'value')===['','Tür-/Fensterkontakte','Warnmeldungen','Hinweise','Batterien','Fertigmelder','Intervallmeldungen','Eigene Gruppe'],'Sechs Hauptgruppen und eigene Gruppe');
check(array_search('GroupName',array_keys($d))<array_search('Op',array_keys($d)) && $d['FinishMinutes']['visible'] && !$d['BatteryMode']['visible'] && !$d['SensorKind']['visible'],'Gruppenauswahl vor den passenden Feldern');
$runEditor($d['GroupName']['onChange'],['GroupName'=>'Warnmeldungen']+$baseRow);
check($editorModule->fields['SensorKindVisible'] && !$editorModule->fields['FinishMinutesVisible'] && !$editorModule->fields['BatteryModeVisible'],'Wechsel zu Warnmeldungen zeigt Sensortyp');
check(str_contains($editorModule->fields['PreviewPush'],'Push ') && str_contains($editorModule->fields['PreviewDisplay'],'Uhr ') && str_contains($editorModule->fields['PreviewSpeech'],'Stimme '),'Gruppenwechsel erhält alle drei eigenen Kanaltexte');
$runEditor($d['GroupName']['onChange'],['GroupName'=>'Batterien','Source'=>911]+$baseRow);
check($editorModule->fields['BatteryModeVisible'] && $editorModule->fields['CellTypeVisible'] && !$editorModule->fields['OpVisible'] && !$editorModule->fields['SensorKindVisible'],'Erkannte Batteriespannung mit passender Gruppe');
$runEditor($d['BatteryMode']['onChange'],['GroupName'=>'Batterien','Source'=>911,'BatteryMode'=>'Batteriestufen']+$baseRow);
check($editorModule->fields['StageEmptyVisible'] && $editorModule->fields['LimitVisible'] && !$editorModule->fields['CellTypeVisible'],'Batteriestufen ohne Spannungseinstellungen');
$runEditor($d['Source']['onChange'],['Source'=>913]+$baseRow);
check(!$editorModule->fields['BatteryModeVisible'] && $editorModule->fields['OpVisible'] && !$editorModule->fields['StageEmptyVisible'],'LOW_BAT ohne unnötige Schwellenwerte');
$runEditor($d['GroupName']['onChange'],['GroupName'=>'Tür-/Fensterkontakte','Source'=>202,'Op'=>'Ein']+$baseRow);
check(!$editorModule->fields['SensorKindVisible'] && !$editorModule->fields['FinishMinutesVisible'] && !$editorModule->fields['LimitVisible'] && $editorModule->fields['OpVisible'],'Kontakt mit Zustand ohne Messgrenzen');
$runEditor($d['Source']['onChange'],['Source'=>303]+$baseRow);
check($editorModule->fields['SensorKindVisible'] && $editorModule->fields['Priority']==='Alarm','Feuchtigkeit als Sensor mit Alarm');
check(!$editorModule->requests && !$editorModule->tile,'Konfigurationswechsel versendet keine Nachrichten');
$values[306]=1;
$door=$open(['Source'=>306,'Op'=>'Status 1','GroupName'=>'Tür-/Fensterkontakte','Title'=>'Kontakt']);
check(str_contains($door['PreviewPush']['caption'],'Tür geöffnet'),'Türen behalten beim Zusammenfassen die passende Benennung');

$m=new InfoCenter();
$samples[600]['VariableUpdated']=1;
$values[600]=85;
$values[202]=true;
$m->rules=[['Source'=>600,'Enabled'=>true,'GroupName'=>'Batterien','BatteryMode'=>'Prozent','AutoPush'=>false],
    ['Source'=>202,'Enabled'=>true,'GroupName'=>'Eigene Gruppe','CustomGroup'=>'Warnmeldung','Op'=>'Status 0','AutoPush'=>false]];
$m->ApplyChanges();
[$b,$w]=$m->tile['groups'];
check($b['ok'] && $b['summary']==='Alle Batterien in Ordnung' && $w['ok'] && $w['summary']==='Keine aktiven Warnmeldungen','Haken für Batterien und Warnmeldung');
check($w['name']==='Warnmeldungen','Eigene Warnmeldung wird der festen Gruppe zugeordnet');
$legacyGroups=new InfoCenter();
$legacyGroups->rules=[
    ['Source'=>202,'GroupName'=>'Eigene Gruppe','CustomGroup'=>'Warnmeldung','Op'=>'Status 0'],
    ['Source'=>301,'GroupName'=>'Warnmeldung','Op'=>'Aus'],
    ['Source'=>306,'GroupName'=>'Warnmeldung','Op'=>'Aus'],
    ['Source'=>305,'GroupName'=>'Warnmeldung','Op'=>'Aus'],
    ['Source'=>1,'GroupName'=>'Kontakte','Op'=>'Ein'],
    ['Source'=>5,'GroupName'=>'Eigene Gruppe','CustomGroup'=>'Wasser','Op'=>'Ein']
];
$converted=json_decode($legacyGroups->GetConfigurationForm(),true)['elements'][0];
check(!$converted['loadValuesFromConfiguration'] && array_column($converted['values'],'GroupName')===[
    'Warnmeldungen','Warnmeldungen','Warnmeldungen','Warnmeldungen','Tür-/Fensterkontakte','Eigene Gruppe'
] && $converted['values'][5]['CustomGroup']==='Wasser','Vier Warnmelder und alte Kontakte im Formular zuordnen, andere Gruppen erhalten');
check(array_column($converted['values'],'State')===array_column($legacyGroups->rules,'Op') && array_unique(array_column($converted['values'],'Op'))===['='],'Auslöser bei Gruppenumbenennung erhalten');
$values[600]=10;
$values[202]=false;
$m->Tick();
[$b,$w]=$m->tile['groups'];
check(!$b['ok'] && !$w['ok'] && count($w['items'])===1 && count($b['items'])===1,'Aktive Warnungen haben keinen Haken');
$samples[600]['VariableUpdated']=$samples[202]['VariableUpdated']=0;
$m->Tick();
[$b,$w]=$m->tile['groups'];
check(!$b['ok'] && !$w['ok'] && $b['invalid'] && $w['invalid'],'Kein Haken bei fehlenden Messwerten');

$m=new InfoCenter();
$out=[];
$fixture[700]=['ObjectName'=>'Keller\Waschmaschine\Power'];
$fixture[705]=['ObjectName'=>'Keller\Tumbler\Power'];
$samples[705]=$samples[700]=['VariableType'=>2,'VariableUpdated'=>1];
$values[700]=$values[705]=1;
$m->rules=[$finish,['Source'=>705,'AutoPush'=>false]+$finish,['Source'=>1,'Enabled'=>false]+$finish];
$m->ApplyChanges();
$group=$m->tile['groups'][0];
check($group['ok'] && $group['summary']==='Keine Geräte in Betrieb' && count($group['machines'])===2 && !$group['items'],'Nur aktivierte Geräte in der ruhenden Gruppe');
$cyclePreview=static function(array $extra=[]) use ($m,$finish) {
    $rule=$extra+['ToLaMetric'=>true,'ToVoiceMonkey'=>true,'AutoPush'=>true,'ToSMS'=>true,'ToMail'=>true]+$finish;
    return array_column(editorFields(json_decode($m->RuleEditor(json_encode($rule)),true)),'caption','name');
};
check($cyclePreview()['PreviewDisplay']==='Vorschau · Waschmaschine nicht in Betrieb','Standby ohne vorherigen Lauf ist nicht fertig');
$values[700]=1843.04;
$runningPreview=$cyclePreview();
foreach (['Display','Speech','Mail','SMS','Push'] as $channel) {
    $text=$runningPreview['Preview'.$channel];
    check(!str_contains($text,'1843') && str_contains($text,$channel==='SMS'?'laeuft':'läuft'),'Laufender Fertigmelder ohne Leistung '.$channel);
}
check(str_contains($cyclePreview(['DisplayText'=>'{zustand} · {roh}'])['PreviewDisplay'],'läuft · 1843.04'),'Eigener Text kann weiterhin die Leistung anzeigen');
$values[700]=120;
$m->Tick();
$hist=json_decode($m->history,true);
$start=time()-42*60-5;
foreach($hist as &$entry) if(!empty($entry['armed'])) $entry['started']=$start;
unset($entry);
$m->history=json_encode($hist);
$m->Tick();
$group=$m->tile['groups'][0];
check($group['summary']==='Waschmaschine läuft seit 42 Minuten' && $group['machines'][0]['start']===date('H:i',$start) && $group['machines'][0]['end']==='–','Laufender Melder zeigt Dauer und Start, kein erfundenes Ende');
$values[700]=1;
$m->Tick();
check(str_contains($m->tile['groups'][0]['summary'],'Ende wird geprüft') && !$m->tile['groups'][0]['items'] && !$out,'Ruhephase erzeugt keine vorzeitige Fertigmeldung');
check($cyclePreview()['PreviewDisplay']==='Vorschau · Waschmaschine · Ende wird geprüft','Wartezeit entspricht der Kachel');
$values[700]=40;
$m->Tick();
check($m->tile['groups'][0]['summary']==='Waschmaschine läuft seit 42 Minuten','Kurze Unterbrechung bewahrt Start und Laufzeit');
$values[700]=1;
$values[705]=100;
$m->Tick();
$hist=json_decode($m->history,true);
$end=$start+2400;
foreach($hist as &$entry) if(isset($entry['belowSince'])) $entry['belowSince']=$end;
unset($entry);
$m->history=json_encode($hist);
$m->Tick();
$group=$m->tile['groups'][0];
$done=$group['items'][0];
check(str_contains($group['summary'],'Waschmaschine fertig um '.date('H:i',$end).' Uhr') && str_contains($group['summary'],'Tumbler läuft') && count($out)===1,'Fertige und laufende Geräte gleichzeitig');
check($group['items'][0]['sourceID']===700 && $group['machines'][0]['sourceID']===705,'Fertigmelder behalten ihre Variablen-ID für die Detailansicht');
check(count($group['items'])+count($group['machines'])===2 && str_contains($group['items'][0]['device'],'Waschmaschine') && str_contains($group['machines'][0]['device'],'Tumbler'),'Geräte in getrennten Zeilen');
check($done['start']===date('H:i',$start) && $done['end']===date('H:i',$end) && $done['duration']==='0:40:00','Aufgeklappte Zeitangaben ohne Wartezeit');
check(!isset($done['taskId']) && !$group['ok'],'Fertiges Gerät und laufendes Gerät ohne Quittierung');
check($cyclePreview()['PreviewDisplay']==='Vorschau · Waschmaschine fertig','Bestätigtes Ende im Meldedialog');
$night=json_decode($m->history,true);
foreach ($night as &$entry) {
    $entry['started']=strtotime('yesterday 22:00');
    if (!empty($entry['ready'])) $entry['ended']=$entry['belowSince']=strtotime('yesterday 23:00');
}
unset($entry);
$m->history=json_encode($night);
$m->Tick();
$group=$m->tile['groups'][0];
$machines=array_column($group['machines'],null,'sourceID');
check($group['total']===2 && !$group['items'] && $machines[700]['phase']==='idle'
    && $machines[705]['phase']==='running' && count($out)===1,'Waschmaschine in Ruhe und laufender Tumbler bleiben über Nacht sichtbar');
$values[700]=100;
$m->Tick();
check(!$m->tile['groups'][0]['items'] && count($m->tile['groups'][0]['machines'])===2 && !str_contains($m->tile['groups'][0]['summary'],'fertig um'),'Neuer Lauf ersetzt die letzte Fertigmeldung');
check($cyclePreview()['PreviewDisplay']==='Vorschau · Waschmaschine läuft','Neustart in der Vorschau');
$m=new InfoCenter();
$m->rules=[$finish];
$m->ApplyChanges();
check($m->tile['groups'][0]['summary']==='Waschmaschine läuft' && $m->tile['groups'][0]['machines'][0]['duration']==='–','Schon laufendes Gerät ohne erfundene Laufzeit');
$samples[700]['VariableUpdated']=0;
$m->Tick();
check(str_contains($m->tile['groups'][0]['summary'],'nicht verfügbar'),'Fehlender Messwert wird nie als Ruhezustand ausgegeben');

$m=new OutputTest();
$m->settings=$settings;
$m->rules=[['Source'=>1,'Enabled'=>true,'AutoPush'=>false,'ToLaMetric'=>true,'ToVoiceMonkey'=>true]];
$values[1]=false;
$m->ApplyChanges();
$values[1]=true;
$m->Tick();
check(count($m->requests)===1 && isset($m->requests[0][2]['model']),'Ohne Lautsprecherauswahl im Melder bleibt Voice Monkey trotz Testauswahl stumm und LaMetric aktiv');

$m=new InfoCenter();
$values[1]=true;
$values[201]=1;
$mailOut=$out=[];
$m->mailTargets=[['MailID'=>91]];
$rule=['Enabled'=>true,'Source'=>1,'Op'=>'Ein','GroupName'=>'Sensoren','AutoPush'=>true,
    'UseGate'=>true,'GateID'=>201,'GateOp'=>'Status 3',
    'ToMail'=>true,'MailSubject'=>'Hinweis {name}','MailText'=>'Status {wert}','MailClear'=>'Wieder OK'];
$m->rules=[$rule];
$m->ApplyChanges();
$m->Tick();
$onlyBlocked = static fn($tile) => ($tile['groups'][0]['total'] ?? 0) === 1
    && $tile['groups'][0]['details'][0]['blocked'] && !$tile['groups'][0]['items'];
check($m->status===102 && isset($m->watch[201]) && !$mailOut && !$out && $onlyBlocked($m->tile),'Status der zweiten Variable sperrt Anzeige und beide Kanäle');
$values[201]=3;
$m->MessageSink(time(),201,VM_UPDATE,[3,true]);
$m->Tick();
check($mailOut===[[91,'Hinweis Tür','Status Ein']] && count($out)===1 && count($m->tile['groups'][0]['items'])===1,'Statuswechsel öffnet Bedingung, eine Mail und ein Push');
$values[201]=1;
$m->MessageSink(time(),201,VM_UPDATE,[1,true]);
check(count($mailOut)===1 && $onlyBlocked($m->tile),'Bei gesperrter Bedingung keine Entwarnung und keine Aufgabe sichtbar');
$values[201]=3;
$m->Tick();
$values[1]=false;
$m->Tick();
check(count($mailOut)===3 && $mailOut[2][2]==='Wieder OK','E-Mail-Entwarnung beim Rücksetzen');
$m->mailTargets=[['MailID'=>92]];
$m->TestChannel('Mail',json_encode($rule));
check($mailOut[3][0]===92 && str_starts_with($mailOut[3][1],'TEST') && count($out)===2,'Kanaltest nur an ausgewählte SMTP-Instanz');
$smtpOK=false;
check(str_contains($m->TestChannel('Mail',json_encode($rule)),'fehlgeschlagen'),'SMTP-Fehler im Test sichtbar');
$smtpOK=true;
$m->mailTargets=[['MailID'=>2]];
$m->rules=[$rule];
$m->ApplyChanges();
$form=json_decode($m->GetConfigurationForm(),true);
check($m->status===201 && $form['actions'][0]['visible'] && str_contains($form['actions'][0]['caption'],'Zeile 1 / E-Mail') && !str_contains(json_encode($form),'PZST_CheckRules'),'Fehler beim Übernehmen statt Prüfbutton');
$m->mailTargets=[['MailID'=>91]];
$m->rules=[['GateID'=>9999]+$rule];
$m->ApplyChanges();
check($m->status===201 && str_contains($m->fields['RuleErrors'],'Bedingung 1 – Variable fehlt'),'Gelöschte Zusatzvariable sichtbar');
$values[1]=true;
$values[201]=1;
$out=$mailOut=[];
$m->rules=[['GateSend'=>false]+$rule];
$m->ApplyChanges();
$m->Tick();
check($m->status===102 && !$m->fields['RuleErrorsVisible'] && $onlyBlocked($m->tile) && !$out && !$mailOut,'Alte Versand-Ausnahme sperrt bei unerfüllter Bedingung nun auch Push und Mail');

$m=new InfoCenter();
$out=$mailOut=[];
$samples[950]=['VariableType'=>2,'VariablePresentation'=>['SUFFIX'=>' W']];
$values[950]=450;
$values[4]=0;
$solar=['Enabled'=>true,'Source'=>950,'Op'=>'Intervall','DeviceLabel'=>'Solarleistung','GroupName'=>'Sensoren',
    'IntervalMinutes'=>30,'UseGate'=>true,'GateID'=>4,'GateOp'=>'>','GateValue'=>'0,5',
    'AutoPush'=>false,'ToMail'=>true,'MailSubject'=>'PV','MailText'=>'{gerät} aktuell {messwert}'];
$m->mailTargets=[['MailID'=>91]];
$m->rules=[$solar];
$m->ApplyChanges();
$m->Tick();
check($m->status===102 && !$m->tile && !$mailOut,'Intervall bei gesperrter Bedingung inaktiv');
$values[4]=2;
$m->MessageSink(time(),4,VM_UPDATE,[2,true]);
$hist=json_decode($m->history,true);
check(abs(current($hist)['next']-time()-1800)<3 && !$mailOut,'Erste Meldung nach vollständigem Intervall');
$values[950]=1234;
$m->MessageSink(time(),950,VM_UPDATE,[1234,true]);
check(!$mailOut && !$m->tile,'Messwertänderung vor dem Termin bleibt unsichtbar und ohne Mail');
$hist[array_key_first($hist)]['next']=time()-5;
$m->history=json_encode($hist);
$m->ApplyChanges();
$m->Tick();
$m->Tick();
check($mailOut===[[91,'PV','Solarleistung aktuell 1234 W']] && !isset($m->tile['tasks']),'Beim Termin aktuellen Wert einmalig ohne Gruppenzeile senden');
$values[4]=0;
$m->Tick();
check(!current(json_decode($m->history,true)) && !$m->tile,'Intervall beim Sperren zurücksetzen');
$dialog=array_column(editorFields(json_decode($m->RuleEditor(json_encode($solar)),true)),null,'name');
$gateFields=array_column($dialog['GatePanel']['items'],null,'name');
check($gateFields['GateRows']['values'][0]['GateValue']==='0,5' && $dialog['IntervalMinutes']['visible'] && !$dialog['Limit']['visible'] && !isset($dialog['MailID']) && $dialog['TestMail']['visible'] && str_contains($dialog['PreviewMail']['caption'],'1234 W'),'Dialog mit Zusatzbedingung, Intervall und Mailvorschau');
foreach (['ToMail','MailText','MailSubject'] as $field) {
    token_get_all('<?php '.$dialog[$field]['onChange'],TOKEN_PARSE);
}
$m->GateVariableChanged(201);
check(in_array('Status 3',array_column($m->fields['GateStateOptions'],'value')),'Assoziationen der zweiten Variable auswählbar');
$m->rules=[['IntervalMinutes'=>0]+$solar];
$m->ApplyChanges();
check($m->status===201,'Kein Versand bei Intervall null');

$editorModule=new OutputTest();
$editorModule->settings=$settings;
$editorModule->mailTargets=[['MailID'=>91]];
$editorModule->rules=[$solar];
$editorModule->ApplyChanges();
$savedForm=json_decode($editorModule->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR);
$savedRow=$savedForm['elements'][0]['values'][0];
$d=$open($savedRow);
check(!array_diff_assoc(['GroupName'=>'Warnmeldungen','GateID'=>0,'GateOp'=>'Ein','GateValue'=>'']+$solar,$savedRow) && $savedRow['GateRows'][0]['GateID']===4 && $d['MailText']['visible'] && array_column($d['GatePanel']['items'],null,'name')['GateRows']['visible'] && $d['IntervalMinutes']['visible'],'Melder mit Intervall, SMTP und Zusatzbedingung wieder öffnen');
$gateItems=array_column($d['GatePanel']['items'],null,'name');
check(!isset($gateItems['UseGate']) && $gateItems['GateRows']['visible'] && !$gateItems['GateMode']['visible'] && !isset($gateItems['GateSend']),'Eine Bedingung ohne Aktivschalter oder Verknüpfung');
$runEditor($d['ToMail']['onChange'],['ToMail'=>false]+$savedRow);
check(!$editorModule->fields['MailTextVisible'] && !$editorModule->fields['TestMailVisible'],'E-Mail direkt ausblenden');
$runEditor($d['Op']['onChange'],['Op'=>'<']+$savedRow);
check(!$editorModule->fields['IntervalMinutesVisible'] && $editorModule->fields['LimitVisible'],'Zurück zum Grenzwert');
$m=new OutputTest();
$m->settings=$settings;
$out=$mailOut=[];
$values[1]=true;
$combined=['Source'=>1,'Op'=>'Ein','Enabled'=>true,'AutoPush'=>true,'ToVoiceMonkey'=>true,'VoiceTarget1'=>'kitchen','ToLaMetric'=>true,'ToMail'=>true];
$m->mailTargets=[['MailID'=>91]];
$m->rules=[$combined];
$m->ApplyChanges();
$m->Tick();
$m->ApplyChanges();
$m->Tick();
check(count($out)===1 && count($m->requests)===2 && count($mailOut)===1 && count($m->tile['groups'][0]['items'])===1,'Alle vier Kanäle und eine Gruppenzeile, keine Wiederholung nach dem Speichern');

$m=new InfoCenter();
$m->mailTargets=[['MailID'=>91],['MailID'=>92],['MailID'=>91]];
$mailOut=[];
$values[1]=true;
$mailRule=['Enabled'=>true,'Source'=>1,'AutoPush'=>false,'ToMail'=>true,'MailID'=>2,'MailClear'=>'Wieder OK'];
$m->rules=[$mailRule];
$m->ApplyChanges();
$m->Tick();
$m->Tick();
check($m->status===102 && array_column($mailOut,0)===[91,92] && count($m->tile['groups'][0]['items'])===1,'Zwei globale SMTP-Instanzen ohne Duplikate, alte lokale Auswahl ignoriert');
$values[1]=false;
$m->Tick();
check(array_column($mailOut,0)===[91,92,91,92] && $mailOut[3][2]==='Wieder OK','Entwarnung an beide SMTP-Instanzen');
$mailOut=[];
$result=$m->TestChannel('Mail',json_encode($mailRule));
check(array_column($mailOut,0)===[91,92] && substr_count($result,'angenommen')===2,'E-Mail-Test an alle globalen Ziele');
$m->mailTargets=[];
$m->ApplyChanges();
check($m->status===201 && str_contains($m->TestChannel('Mail',json_encode($mailRule)),'Nachrichtenkanäle') && count($mailOut)===2,'Ohne globale Auswahl kein Versand an früheres Ziel');
$m->mailTargets=[['MailID'=>91],['MailID'=>2]];
$m->ApplyChanges();
$values[1]=true;
$m->Tick();
check($m->status===201 && count($mailOut)===3 && $mailOut[2][0]===91,'Ungültige SMTP-Instanz blockiert gültige Ziele nicht');
$m->rules=[['ToMail'=>false,'AutoPush'=>true]+$mailRule];
$m->ApplyChanges();
$m->Tick();
check($m->status===102 && count($mailOut)===3,'Deaktivierter E-Mail-Schalter ignoriert SMTP-Ziele');
$panel=json_decode($m->GetConfigurationForm(),true)['elements'][3]['items'][4];
check($panel['items'][0]['name']==='MailTargets' && $panel['items'][0]['columns'][0]['edit']['type']==='CheckBox' && array_slice(array_column($panel['items'][0]['values'],'MailID'),0,2)===[91,92],'Zentrale Auswahl auf Symcon-SMTP beschränkt');

$editorModule=new OutputTest();
$interval=['GroupName'=>'Intervallmeldungen','Op'=>'>','GateRows'=>'[]','AutoPush'=>true,'ToMail'=>false]+$solar;
$d=$open($interval);
check($d['IntervalMinutes']['visible'] && !$d['Op']['visible'] && !$d['Limit']['visible'] && !$d['FinishMinutes']['visible'],'Intervallgruppe öffnet direkt das Minutenfeld');
$runEditor($d['GroupName']['onChange'],$interval);
check($editorModule->fields['IntervalMinutesVisible'] && !$editorModule->fields['OpVisible'] && !$editorModule->fields['LimitVisible'],'Wechsel zur Intervallgruppe blendet Vergleich aus');
$runEditor($d['GroupName']['onChange'],['GroupName'=>'Warnmeldungen','Op'=>'Intervall']+$interval);
check(!$editorModule->fields['IntervalMinutesVisible'] && $editorModule->fields['OpVisible'],'Wechsel zurück zum Sensor zeigt Vergleich');
$out=[];
$editorModule->rules=[$interval];
$editorModule->ApplyChanges();
$editorModule->Tick();
check($editorModule->status===102 && !$out && !$editorModule->tile,'Intervallgruppe vor dem ersten Termin ausgeblendet');
$hist=json_decode($editorModule->history,true);
$hist[array_key_first($hist)]['next']=time()-2;
$editorModule->history=json_encode($hist);
$editorModule->MessageSink(time(),950,VM_UPDATE,[1234,true]);
check(!$out && !$editorModule->tile,'Fällige Meldung wartet auf den gemeinsamen Prüfzyklus');
$editorModule->Tick();
check(count($out)===1 && !isset($editorModule->tile['tasks']),'Intervallgruppe sendet einmal je Termin ohne Gruppenzeile');
check($editorModule->tile['groups'][0]['summary']==='Solarleistung · 1234 W' && $editorModule->timerIntervals===['Check'=>15000],'Ein gemeinsamer Timer für Messwert und Anzeige während 15 Sekunden');
$values[950]=2345;
$editorModule->MessageSink(time(),950,VM_UPDATE,[2345,true]);
check(str_contains($editorModule->tile['groups'][0]['summary'],'1234 W'),'Weitere Messwerte überschreiben die fällige Meldung nicht');
$values[950]=1234;
$hist=json_decode($editorModule->history,true);
check(abs(current($hist)['tile']['until']-microtime(true)-15)<1,'Anzeige für etwa 15 Sekunden');
$editorModule->Tick();
$hist=json_decode($editorModule->history,true);
check(!$editorModule->tile && !isset(current($hist)['tile']) && count($out)===1,'Ausblenden beim nächsten Prüflauf ohne erneuten Versand');
$hist[array_key_first($hist)]['next']=time()-1;
$editorModule->history=json_encode($hist);
$editorModule->Tick();
check(count($out)===2 && !empty($editorModule->tile['groups']),'Beim nächsten Intervall wieder sichtbar');

function PZST_MailChanged(int $id,string $targets): void {
    $GLOBALS['editorModule']->MailChanged($targets);
}
$editorModule=new OutputTest();
$editorModule->mailTargets=[['MailID'=>91,'Selected'=>true],['MailID'=>92,'Selected'=>true]];
$choice=['MailSelection'=>'[92]']+$mailRule;
$boxes=$open($choice)['MailChoices'];
check($boxes['visible'] && array_column($boxes['items'],'value')===[false,true],'SMTP-Schalter mit gespeicherter Auswahl öffnen');
$runEditor($boxes['items'][0]['onChange'],['MailInstance91'=>true,'MailInstance92'=>false]);
check($editorModule->fields['MailSelection']==='[91]','SMTP-Schalter speichert die gewählten IDs');
$values[1]=true;
$mailOut=[];
$editorModule->rules=[$choice];
$editorModule->ApplyChanges();
$editorModule->Tick();
$editorModule->TestChannel('Mail',json_encode($choice));
$values[1]=false;
$editorModule->Tick();
check(array_column($mailOut,0)===[92,92,92],'Automatisch, im Test und bei Entwarnung nur die eingeschaltete SMTP-Instanz');
$choice['MailSelection']='[]';
check(str_contains($editorModule->TestChannel('Mail',json_encode($choice)),'im Melder') && count($mailOut)===3,'Ohne Schalter kein automatisches Ausweichen auf alle Instanzen');
$editorModule->mailTargets[1]['Selected']=false;
$choice['MailSelection']='[92]';
$editorModule->TestChannel('Mail',json_encode($choice));
check(count($mailOut)===3 && count($open($choice)['MailChoices']['items'])===1,'Zentral deaktiviertes Ziel bleibt gesperrt');
check(!$open(['ToMail'=>false])['MailChoices']['visible'],'SMTP-Auswahl bei deaktiviertem E-Mail-Kanal ausblenden');

function PZST_StoreConditions(int $id,string $rows): void {
    $GLOBALS['editorModule']->StoreConditions($rows);
}
function PZST_StateConditionEditor(int $id,int $source,string $op,string $state): string {
    return $GLOBALS['editorModule']->StateConditionEditor($source,$op,$state);
}
$editorModule=new OutputTest();
$oldGate=['GateID'=>201,'GateOp'=>'Status 3','GateValue'=>''];
$row=['Source'=>1,'Enabled'=>true,'AutoPush'=>true,'Op'=>'Ein','GroupName'=>'Sensoren','UseGate'=>true]+$oldGate;
$form=$open($row);
$panel=$form['GatePanel'];
check($panel['type']==='ExpansionPanel' && !$panel['expanded'] && array_search('GatePanel',array_keys($form))===array_search('Source',array_keys($form))+1,'Zusatzbedingungen direkt unter Variable eingeklappt');
$list=array_column($panel['items'],null,'name')['GateRows'];
check($list['values']===[['GateID'=>201,'GateOp'=>'=','GateValue'=>'','GateState'=>'Status 3']] && $list['add'] && $list['delete'],'Einzelbedingung als erste bearbeitbare Zeile');
$id=32997;
$GateRows=$oldGate;
$conditionFields=array_column(eval($list['form']),null,'name');
check(in_array('Status 3',array_column($conditionFields['GateState']['options'],'value')) && !$conditionFields['GateValue']['visible'],'Zeileneditor zeigt Assoziationen ohne Vergleichswert');
$second=['GateID'=>4,'GateOp'=>'>','GateValue'=>'0,5'];
$runEditor($list['onAdd'],['GateRows'=>[$oldGate,$second]]);
$gateColumn=array_column(json_decode($editorModule->GetConfigurationForm(),true)['elements'][0]['columns'],null,'name')[$list['name']];
check($gateColumn['edit']['type']==='List' && $gateColumn['save'] && $gateColumn['add']===[] && count($panel['items'])===2,'Bedingungsliste wird direkt als Unterliste gespeichert');
// Simulate the parent list saving only its declared columns after closing the dialog.
$roundTrip=new OutputTest();
$roundTrip->rules=[['GateRows'=>json_encode([$oldGate,$second]),'GateMode'=>'any','GateList'=>json_encode([$oldGate])]+$row];
foreach ([2,1,0] as $remaining) {
    $roundTrip->ApplyChanges();
    $parentList=json_decode($roundTrip->GetConfigurationForm(),true)['elements'][0];
    $current=$parentList['values'][0];
    $nested=array_column($open($current)['GatePanel']['items'],null,'name')['GateRows'];
    check(count($nested['values'])===$remaining && $current['GateMode']==='any' && !$current['GateID']
        && !isset($current['GateList']) && (!$remaining || end($nested['values'])['GateID']===4),
        'Nach Übernehmen und erneutem Öffnen verbleiben '.$remaining.' Zusatzbedingungen');
    check(isset($roundTrip->watch[201])===($remaining===2) && isset($roundTrip->watch[4])===($remaining>0),
        'Nur verbleibende Bedingungen überwachen · '.$remaining);
    if ($remaining) {
        $entries=array_slice($nested['values'],1);
        $runEditor($nested['onDelete'],[$nested['name']=>$entries]);
        $current[$nested['name']]=$entries;
        $saved=array_intersect_key($current,array_column($parentList['columns'],null,'name'));
        $roundTrip->rules=json_decode(json_encode([$saved],JSON_THROW_ON_ERROR),true);
    }
}
$row[$list['name']]=[$oldGate,$second];
check(!isset($editorModule->fields['GateRows']) && $row['GateRows']===[$oldGate,$second],'Mehrere Bedingungen im Melder speichern');
$values[1]=true;
$values[201]=3;
$values[4]=0;
$out=[];
$m=new InfoCenter();
$m->rules=[$row];
$m->ApplyChanges();
$m->Tick();
check(!$out && $onlyBlocked($m->tile) && isset($m->watch[201],$m->watch[4]),'UND sperrt bei nur einem Treffer und überwacht beide Variablen');
$values[4]=1;
$m->MessageSink(time(),4,VM_UPDATE,[1,true]);
check(count($out)===1 && count($m->tile['groups'][0]['items'])===1,'UND öffnet bei Änderung der zweiten Zusatzvariable');
$values[201]=1;
$m->MessageSink(time(),201,VM_UPDATE,[1,true]);
check($onlyBlocked($m->tile),'Erste Zusatzvariable sperrt die Meldung wieder, der Melder bleibt überwacht');
$m=new InfoCenter();
$m->rules=[['GateMode'=>'any']+$row];
$out=[];
$m->ApplyChanges();
$m->Tick();
check(count($out)===1,'ODER benötigt nur einen erfüllten Vergleich');
$values[4]=0;
$m->MessageSink(time(),4,VM_UPDATE,[0,true]);
check($onlyBlocked($m->tile),'ODER schliesst ohne Treffer');
$runEditor($list['onEdit'],['GateRows'=>[$oldGate,['GateID'=>9999]+$second]]);
$m->rules=[['GateRows'=>[$oldGate,['GateID'=>9999]+$second]]+$row];
$m->ApplyChanges();
check($m->status===201 && str_contains($m->fields['RuleErrors'],'Bedingung 2'),'Fehler nennt die betroffene Bedingung');
$runEditor($list['onDelete'],['GateRows'=>[]]);
$row[$list['name']]=[];
$m->rules=[$row];
$m->ApplyChanges();
check($row['GateRows']===[] && $m->status===102 && !isset($m->watch[201]) && !isset($m->watch[4]),'Leere Liste entfernt frühere Bedingungen und Überwachung');
$out=[];
$m->Tick();
check(count($out)===1 && count($m->tile['groups'][0]['items'])===1,'Ohne Zusatzbedingungen gilt der Hauptauslöser sofort');
$emptyPanel=array_column($open($row)['GatePanel']['items'],null,'name');
check(!isset($emptyPanel['UseGate']) && $emptyPanel['GateRows']['visible'] && !$emptyPanel['GateRows']['values'] && !$emptyPanel['GateMode']['visible'] && !isset($emptyPanel['GateSend']),'Leere Liste direkt zum Hinzufügen bereit');
check(!$editorModule->fields['GateModeVisible'],'Letzte Zeile blendet Zusatzoptionen aus');
$runEditor($list['onAdd'],['GateRows'=>[$oldGate]]);
check(!$editorModule->fields['GateModeVisible'] && $editorModule->fields['GatePanel']==='Zusatzbedingungen · 1','Erste Zeile aktiviert Bedingungen automatisch');
$runEditor($list['onAdd'],['GateRows'=>[$oldGate,$second]]);
check($editorModule->fields['GateModeVisible'],'Ab zwei Bedingungen UND und ODER einblenden');
$m->rules=[['UseGate'=>false,'GateRows'=>[$oldGate,$second]]+$row];
$m->ApplyChanges();
$out=[];
$m->Tick();
check(!$out && isset($m->watch[201],$m->watch[4]),'Gefüllte Liste gilt unabhängig vom früheren Schalter');

$m=new OutputTest();
$m->settings=$settings;
$values[4]=0;
$m->rules=[['GateSend'=>false,'IntervalMinutes'=>2,'ToMail'=>false,'ToLaMetric'=>true,'GroupName'=>'Intervallmeldungen']+$solar];
$m->ApplyChanges();
$m->Tick();
check(!$m->tile && !$m->requests && !current(json_decode($m->history,true)),'LaMetric startet trotz früherer Ausnahme kein Intervall bei gesperrtem Melder');
$values[4]=1;
$m->MessageSink(time(),4,VM_UPDATE,[1,true]);
$next=current(json_decode($m->history,true))['next'];
check(abs($next-time()-120)<3 && !$m->requests,'LaMetric wartet nach Freigabe volle zwei Minuten');
$hist=json_decode($m->history,true);
$hist[array_key_first($hist)]['next']=time()-1;
$m->history=json_encode($hist);
$values[4]=0;
$m->Tick();
check(!$m->requests && !$m->tile && !current(json_decode($m->history,true)),'Fällige Intervallmeldung bei gesperrter Bedingung verworfen');

function PZST_TestOutput(int $id, bool $voice, string $draft): string {
    return $GLOBALS['speakerTest']->TestOutput($voice,$draft);
}
$speakerTest=new SpeakerTest();
$speakerTest->settings=$settings;
$speakerTest->reply=['success'=>true,'data'=>'OK'];
$voicePanel=json_decode($speakerTest->GetConfigurationForm(),true)['elements'][3]['items'][3]['items'];
$voiceList=array_column($voicePanel,null,'name')['VoiceSpeakers'];
$voiceButton=array_column($voicePanel,null,'caption')['Testansage senden'];
check(!$voiceList['delete'] && !$voiceList['add'] && array_column($voiceList['columns'],'name')===['Speaker','DeviceID'],'Voice Monkey verwaltet die Liste ohne Checkbox oder Löschen');
$inputs=['VoiceURL'=>$settings['VoiceURL'],'VoiceToken'=>'draft-token'];
check(str_contains($runEditor($voiceButton['onClick'],$inputs),'markieren') && !$speakerTest->requests,'Testbutton ohne markierte Zeile sendet nichts');
$runEditor($voiceButton['onClick'],['VoiceSpeakers'=>['Speaker'=>'Bad','DeviceID'=>'new']]+$inputs);
check(count($speakerTest->requests)===1 && $speakerTest->requests[0][2]['device']==='new' && $speakerTest->requests[0][2]['token']==='draft-token','Markierter Lautsprecher vor Übernehmen mit aktuellen Zugangsdaten getestet');

function PZST_SMSChanged(int $id,string $targets): void {
    $GLOBALS['editorModule']->SMSChanged($targets);
}
$editorModule=new OutputTest();
$editorModule->targets=[];
$blank=$open(['Source'=>1,'AutoPush'=>false]);
foreach (['AutoPush','ToMail','ToVoiceMonkey','ToLaMetric','ToSMS'] as $field) {
    check(!$blank[$field]['visible'],'Ohne Konfiguration ausgeblendet '.$field);
}
$form=json_decode($editorModule->GetConfigurationForm(),true);
check(!array_column($form['elements'][0]['columns'],null,'name')['AutoPush']['add'],'Neuer Melder ohne Ziel-Visu startet ohne Push');
$editorModule->targets=[['VisuID'=>2]];
$editorModule->settings=$settings;
$editorModule->mailTargets=[['MailID'=>91]];
$editorModule->limits['SMSInstance']=93;
$recipients=[
    ['Recipient'=>'A','Number'=>'+41 79 000 00 01'],
    ['Recipient'=>'A','Number'=>'0041790000001'],
    ['Recipient'=>'B','Number'=>'+41 79 000 00 02'],
    ['Recipient'=>'Falsch','Number'=>'abc']
];
$editorModule->settings['SMSRecipients']=json_encode($recipients);
$values[1]=true;
$smsRule=['Source'=>1,'Enabled'=>true,'AutoPush'=>false,'ToSMS'=>true,'Op'=>'Ein','SMSText'=>'Sensor {wert}','SMSClear'=>'Alles OK'];
$d=$open($smsRule);
foreach (['AutoPush','ToMail','ToVoiceMonkey','ToLaMetric','ToSMS'] as $field) {
    check($d[$field]['visible'],'Konfigurierter Kanal verfügbar '.$field);
}
$boxes=$d['SMSChoices']['items'];
check(count($boxes)===2 && !array_filter(array_column($boxes,'value')) && str_contains($boxes[0]['caption'],'0001'),'SMS-Nummern normalisiert, maskiert und nicht vorausgewählt');
check(str_contains($d['PreviewSMS']['caption'],'Sensor Ein') && isset($d['TestSMS']['confirm']),'SMS mit Vorschau und Kostenbestätigung');
$runEditor($boxes[0]['onChange'],[$boxes[0]['name']=>true,$boxes[1]['name']=>true]);
$smsRule['SMSSelection']=$editorModule->fields['SMSSelection'];
$editorModule->rules=[$smsRule];
$out=$smsOut=[];
$editorModule->ApplyChanges();
$editorModule->Tick();
$editorModule->Tick();
check($editorModule->status===102 && $smsOut===[[93,'+41790000001','Sensor Ein'],[93,'+41790000002','Sensor Ein']] && !$out && count($editorModule->tile['groups'][0]['items'])===1,'Zwei SMS mit einer Gruppenzeile ohne doppelte Nummer');
$values[1]=false;
$editorModule->Tick();
check(count($smsOut)===4 && $smsOut[3][2]==='Alles OK','SMS-Entwarnung an beide Ziele');
$one=['SMSSelection'=>json_encode([json_decode($smsRule['SMSSelection'])[0]])]+$smsRule;
$editorModule->TestChannel('SMS',json_encode(['SMSText'=>str_repeat('ä',200),'AutoPush'=>true]+$one));
check(count($smsOut)===5 && $smsOut[4][2]==='TEST '.str_repeat('ae',77).'a' && !$out,'SMS-Test auf 160 Zeichen begrenzt und isoliert');
$editorModule->settings['SMSRecipients']=json_encode([['Number'=>'+41790000003','Recipient'=>'A']]);
check(str_contains($editorModule->TestChannel('SMS',json_encode($one)),'geändert') && count($smsOut)===5,'Geänderte Nummer ohne erneute Auswahl gesperrt');
$editorModule->settings['SMSRecipients']=json_encode($recipients);
$smsResult=false;
check(str_contains($editorModule->TestChannel('SMS',json_encode($one)),'nicht bestätigt'),'SMS-Fehler erkannt');
$smsResult=true;
check(str_contains($editorModule->TestChannel('SMS',json_encode($one)),'angenommen'),'Auch boolesche SMS-Bestätigung akzeptiert');

$smsForm=json_decode($editorModule->GetConfigurationForm(),true);
check(str_contains($smsForm['actions'][0]['caption'],'bereits vorhanden') && str_contains($smsForm['actions'][0]['caption'],'Ländervorwahl'),'Doppelte und ungültige Nummern im Formular erklären');
$editorModule->limits['SMSInstance']=0;
check($open($one)['ToSMS']['visible'] && str_contains($editorModule->TestChannel('SMS',json_encode($one)),'SMS-Instanz'),'Bereits aktive Ausgabe bleibt bei fehlender Instanz korrigierbar');
$editorModule->limits['SMSInstance']=93;
$editorModule->rules=[['AutoPush'=>true,'ToVoiceMonkey'=>true,'VoiceTarget1'=>'kitchen','ToLaMetric'=>true,'ToMail'=>true,'MailSelection'=>'[91]']+$one];
$editorModule->requests=$smsOut=$mailOut=$out=[];
$values[1]=true;
$editorModule->ApplyChanges();
$editorModule->Tick();
$editorModule->Tick();
check(count($smsOut)===1 && count($mailOut)===1 && count($out)===1 && count($editorModule->requests)===2 && count($editorModule->tile['groups'][0]['items'])===1,'Alle fünf Kanäle gemeinsam, eine Gruppenzeile');

$six=clone $editorModule;
$six->settings+=['PushoverToken'=>str_repeat('T',30),'PushoverUser'=>str_repeat('U',30)];
$six->rules[0]['ToPushover']=true;
$six->ApplyChanges();
$six->Tick();
check(count($six->requests)===3 && count($smsOut)===1 && count($mailOut)===1 && count($out)===1,
    'Nachträglich aktiviertes Pushover wiederholt bestehende fünf Ausgaben nicht');
$six->history='{}';
$six->requests=$smsOut=$mailOut=$out=[];
$six->ApplyChanges();
$six->Tick();
$six->Tick();
check(count($six->requests)===3 && $six->requests[2][0]==='https://api.pushover.net/1/messages.json'
    && count($smsOut)===1 && count($mailOut)===1 && count($out)===1 && count($six->tile['groups'][0]['items'])===1,
    'Sechs Kanäle zusammen, jeder einmal und eine Kachelmeldung');

function PZST_PushChanged(int $id,bool $push,bool $display,bool $speech): void {
    $GLOBALS['editorModule']->PushChanged($push,$display,$speech);
}
function PZST_SpeakerChanged(int $id,string $targets): void {
    $GLOBALS['editorModule']->SpeakerChanged($targets);
}
$editorModule->settings['VoiceSpeakers']=json_encode([['DeviceID'=>'kitchen','Speaker'=>'Küche'],['DeviceID'=>'office','Speaker'=>'Büro']]);
$editorModule->mailTargets=[['MailID'=>91],['MailID'=>92]];
function PZST_TestChannel(int $id,string $channel,string $row): string {
    return $GLOBALS['editorModule']->TestChannel($channel,$row);
}
$originalModule=$editorModule;
$editorModule=clone $originalModule;
$draftTests=['DisplayText'=>'Nur Uhr','DisplayCycles'=>5,'DisplaySound'=>'water2','DisplayIcon'=>'custom','DisplayIconID'=>'i34',
    'Sound'=>'duck','Title'=>'Neu','Body'=>'Handy','MailSubject'=>'Post','SMSText'=>'Kurz','Enabled'=>false]+$editorModule->rules[0];
$buttons=$open($draftTests);
$editorModule->rules=[];
$editorModule->requests=$smsOut=$mailOut=$out=[];
$beforeTest=$editorModule->history;
$runEditor($buttons['TestPush']['onClick'],['Body'=>'Neuer Text']);
check(count($out)===1 && $out[0][2]==='Neuer Text' && $out[0][4]==='duck','Push-Schaltfläche mit neuer Eingabe und unverändertem Ton ohne gespeicherten Melder');
$runEditor($buttons['TestDisplay']['onClick'],['DisplayCycles'=>0,'DisplayText'=>'Neu {wert}']);
$model=$editorModule->requests[0][2]['model'];
check($model['frames'][0]===['text'=>'Neu Ein','icon'=>'i34'] && $model['cycles']===0 && $model['sound']['id']==='water2','LaMetric-Schaltfläche mit aktueller Dauer, Text und Icon');
$speakers=['Speaker'.bin2hex('kitchen')=>false,'Speaker'.bin2hex('office')=>true];
$runEditor($buttons['TestSpeech']['onClick'],['SpeechText'=>'Neue Ansage']+$speakers);
check($editorModule->requests[1][2]['device']==='office' && $editorModule->requests[1][2]['speech']==='Neue Ansage','Sprachtest verwendet direkt die geänderten Schalter');
$runEditor($buttons['TestMail']['onClick'],['MailInstance91'=>false,'MailInstance92'=>true,'MailText'=>'Neue Mail']);
check($mailOut===[[92,'TEST – Post','Neue Mail']],'Mail-Test mit ungespeichertem Ziel und Text');
$switches=$buttons['SMSChoices']['items'];
$runEditor($buttons['TestSMS']['onClick'],[$switches[0]['name']=>false,$switches[1]['name']=>true,'SMSText'=>'Neu']);
check($smsOut===[[93,'+41790000002','TEST Neu']],'SMS-Test nur an aktuell markierte Nummer');
$smsInstances=[93,94];
$editorModule->settings['SMSTargets']=json_encode([['SMSID'=>93,'Selected'=>true],['SMSID'=>94,'Selected'=>true]]);
$multiSMS=$open(['SMSGateway'=>93]+$one);
check(array_column($multiSMS['SMSGateway']['options'],'value')===[0,93,94],'Aktive SMS-Instanzen im Melder auswählbar');
$runEditor($multiSMS['TestSMS']['onClick'],['SMSGateway'=>94,'SMSText'=>'Andere Instanz',$switches[0]['name']=>true,$switches[1]['name']=>false]);
check(array_pop($smsOut)===[94,'+41790000001','TEST Andere Instanz'],'SMS-Test mit ungespeicherter Instanz und Empfängerauswahl');
unset($smsInstances,$editorModule->settings['SMSTargets']);
$runEditor($buttons['TestSMS']['onClick'],[$switches[0]['name']=>false,$switches[1]['name']=>false]);
$runEditor($buttons['TestSpeech']['onClick'],array_fill_keys(array_keys($speakers),false));
$runEditor($buttons['TestMail']['onClick'],['MailInstance91'=>false,'MailInstance92'=>false]);
check(count($smsOut)===1 && count($mailOut)===1 && count($editorModule->requests)===2 && count($out)===1,'Abgewählte Empfänger bleiben bei Einzeltests ausgeschlossen');
check(!$editorModule->rules && $beforeTest===$editorModule->history,'Einzeltests ohne Übernehmen und ohne Zustandsänderung');
$editorModule=$originalModule;
$panelRow=['AutoPush'=>false,'ToLaMetric'=>false,'VoiceTarget2'=>'office']+$editorModule->rules[0];
$rawEditor=json_decode($editorModule->RuleEditor(json_encode($panelRow)),true);
$panels=array_values(array_filter($rawEditor,fn($f)=>str_starts_with($f['name'],'Channel')));
check(array_column($panels,'name')===['ChannelPush','ChannelDisplay','ChannelSpeech','ChannelMail','ChannelSMS','ChannelPushover'],'Feste Reihenfolge auch bei inaktivem Push und LaMetric');
check(array_column($panels,'caption')===['Push · Aus','LaMetric · Aus','Voice Monkey · Aktiv · 2 Lautsprecher','E-Mail · Aktiv · 1 SMTP-Instanz','SMS · Aktiv · 1 Empfänger','Pushover · Aus'],'Kanalstatus und Empfängerzahl im Titel');
foreach ($panels as $panel) {
    $key=substr($panel['name'],7);
    $items=array_column($panel['items'],'name');
    check($panel['visible']===($key!=='Pushover') && !$panel['expanded'] && $panel['type']==='ExpansionPanel' && $panel['items'][0]['type']==='CheckBox'
        && in_array('Test'.$key,$items) && in_array($key==='Display'?'PreviewDisplayRow':'Preview'.$key,$items) && in_array('Placeholders'.$key,$items),'Geschlossener Bereich mit Schalter, Vorschau und Test '.$key);
}
$reopened=json_decode($editorModule->RuleEditor(json_encode(['AutoPush'=>true,'ToSMS'=>false,'ToVoiceMonkey'=>false]+$panelRow)),true);
check(array_column($reopened,'name')===array_column($rawEditor,'name'),'Reihenfolge nach Kanalwechsel und erneutem Öffnen unverändert');
$d=$open($panelRow);
$runEditor($d['AutoPush']['onChange'],['AutoPush'=>true]+$panelRow);
check($editorModule->fields['ChannelPush']==='Push · Aktiv · 1 Visu','Push-Titel beim Einschalten aktualisieren');
$runEditor($d['ToVoiceMonkey']['onChange'],['ToVoiceMonkey'=>false]+$panelRow);
check($editorModule->fields['ChannelSpeech']==='Voice Monkey · Aus','Voice Monkey Titel beim Ausschalten aktualisieren');
$runEditor($d['SpeakerChoices']['items'][0]['onChange'],['Speaker'.bin2hex('kitchen')=>true,'Speaker'.bin2hex('office')=>false]);
check($editorModule->fields['ChannelSpeech']==='Voice Monkey · Aktiv · 1 Lautsprecher','Lautsprecheranzahl sofort aktualisieren');
$runEditor($d['MailChoices']['items'][0]['onChange'],['MailInstance91'=>true,'MailInstance92'=>true]);
check($editorModule->fields['ChannelMail']==='E-Mail · Aktiv · 2 SMTP-Instanzen','SMTP-Anzahl sofort aktualisieren');
$editorModule->SMSChanged('[]');
check($editorModule->fields['ChannelSMS']==='SMS · Aktiv · Keine Auswahl','Fehlende SMS-Auswahl im Titel');
$editorModule->StoreConditions(json_encode([$oldGate,$second]));
check($editorModule->fields['GatePanel']==='Zusatzbedingungen · 2','Anzahl der Zusatzbedingungen im Titel');
$editorModule=new OutputTest();
$editorModule->targets=[];
$d=$open(['Source'=>1,'AutoPush'=>false]);
foreach (['Push','Display','Speech','Mail','SMS','Pushover'] as $key) {
    check(!$d['Channel'.$key]['visible'],'Nicht eingerichtetes Panel ausblenden '.$key);
}

$m=new InfoCenter();
$values[1]=$values[202]=true;
$samples[202]=['VariableType'=>0,'VariableUpdated'=>time()];
$fixture[1]=['ObjectName'=>'Erdgeschoss\\Fenster Bad\\Status'];
$values[700]=0;
$m->rules=[
    ['Enabled'=>true,'Source'=>700,'Op'=>'<=','Limit'=>'5','GroupName'=>'Fertigmelder','AutoPush'=>false],
    ['Enabled'=>true,'Source'=>202,'Op'=>'Ein','GroupName'=>'Tür-/Fensterkontakte','AutoPush'=>false],
    ['Enabled'=>true,'Source'=>1,'Op'=>'Ein','GroupName'=>'Tür-/Fensterkontakte','AutoPush'=>false],
    ['Enabled'=>true,'Source'=>950,'Op'=>'Intervall','GroupName'=>'Intervallmeldungen','AutoPush'=>false],
    ['Enabled'=>true,'Source'=>4,'Op'=>'Intervall','GroupName'=>'Intervallmeldungen','AutoPush'=>false]
];
$values[4]=500;
$m->ApplyChanges();
check(array_column($m->tile['groups'],'name')===['Tür-/Fensterkontakte','Fertigmelder'],'Bisherige Reihenfolge bleibt vor dem Verschieben erhalten');
function PZST_MelderMoved(int $id): void { $GLOBALS['dragModule']->MelderMoved(); }
$dragModule=$m;
$dragList=json_decode($m->GetConfigurationForm(),true)['elements'][0];
$runEditor($dragList['onChangeOrder'],[]);
check($m->fields['UseMelderOrder'] && !$m->useMelderOrder && $m->tile['groups'][0]['name']==='Tür-/Fensterkontakte','Verschieben ändert nur den Entwurf');
$m->useMelderOrder=$m->fields['UseMelderOrder'];
$m->ApplyChanges();
check(array_column($m->tile['groups'],'name')===['Fertigmelder','Tür-/Fensterkontakte'],'Auch reine Kachelmeldungen warten auf den Termin');
$hist=json_decode($m->history,true);
foreach($hist as $key=>$state)if(isset($state['next']))$hist[$key]['next']=time()-1;
$m->history=json_encode($hist);
$m->Tick();
check(array_column($m->tile['groups'],'name')===['Fertigmelder','Tür-/Fensterkontakte','Intervallmeldungen'],'Reihenfolge folgt der Melderliste');
check(count($m->tile['groups'][1]['items'])===2,'Beide offenen Kontakte unter Kontakte');
check(count($m->tile['groups'][2]['items'])===2,'Intervallmessungen getrennt untereinander');
$readings=$m->tile['groups'][2];
check(array_column($readings['items'],'sourceID')===[950,4] && $readings['summary']===implode("\n",array_map(static fn($item)=>$item['device'].' · '.$item['value'],$readings['items'])),'Intervallwerte einzeln ohne Gruppenüberschrift');
$beforeMove=$m->rules;
$m->rules=[$beforeMove[4],$beforeMove[1],$beforeMove[0],$beforeMove[2],$beforeMove[3]];
$m->ApplyChanges();
check(array_column($m->tile['groups'],'name')===['Intervallmeldungen','Tür-/Fensterkontakte','Fertigmelder']
    && array_column($m->tile['groups'][0]['items'],'sourceID')===[4,950],'Verschieben ändert Gruppenfolge und Reihenfolge der Intervallwerte ohne Zeitverlust');
$m->rules=$beforeMove;
$m->ApplyChanges();
$hist=json_decode($m->history,true);
foreach($hist as $key=>$state) {
    if(isset($state['tile'])) {
        $hist[$key]['next']=time()-1;
        break;
    }
}
$m->history=json_encode($hist);
$m->Tick();
check(count($m->tile['groups'][2]['items'])===1 && $m->timerIntervals===['Check'=>15000] && count($m->tile['groups'][1]['items'])===2,'Nur abgelaufene Meldung entfernen und übrige Anzeigen erhalten');
$m->Tick();
check(array_column($m->tile['groups'],'name')===['Fertigmelder','Tür-/Fensterkontakte'],'Beim Ausblenden bleibt die Reihenfolge der übrigen Gruppen erhalten');

$smsOut=[];
$smsResult='accepted';
$m=new OutputTest();
$m->limits['SMSInstance']=93;
$m->settings['SMSRecipients']=json_encode($recipients);
$testSMS=['SMSText'=>'{name} geöffnet · ÄÖÜ äöü ß','SMSClear'=>'Tür zu','Source'=>1]+$one;
$m->TestChannel('SMS',json_encode($testSMS));
check($smsOut[0][2]==='TEST Tuer geoeffnet · AeOeUe aeoeue ss','SMS immer mit umgeschriebenen Umlauten');
$testSMS['SMSText']="{name} geo\u{0308}ffnet · ÄÖÜ äöü ß";
$m->TestChannel('SMS',json_encode($testSMS));
check($smsOut[1][2]==='TEST Tuer geoeffnet · AeOeUe aeoeue ss','Umschreibung für SMS inklusive Platzhalter');
$d=array_column(editorFields(json_decode($m->RuleEditor(json_encode($testSMS)),true)),null,'name');
check(str_contains($d['PreviewSMS']['caption'],'Tuer geoeffnet') && str_contains($d['ClearPreviewSMS']['caption'],'Tuer zu'),'SMS-Vorschau und Entwarnung stimmen überein');
$m->TestChannel('SMS',json_encode(['SMSText'=>str_repeat('ü',160)]+$testSMS));
check(strlen($smsOut[2][2])===160,'SMS-Länge nach der Umschreibung begrenzen');

$m=new InfoCenter();
$out=[];
$values[4]=0;
$m->rules=[['Source'=>4,'Enabled'=>true,'GroupName'=>'Fertigmelder','Op'=>'<=','Limit'=>'5','FinishMinutes'=>0,'AutoPush'=>true]];
$m->ApplyChanges();
foreach ([80,0,0] as $values[4]) $m->Tick();
check(count($out)===1 && $m->tile['groups'][0]['ok'] && $m->tile['groups'][0]['items'][0]['phase']==='finished','Fertigmeldung mit grünem Haken ohne Wiederholung');
$midnight=strtotime('today');
$cycles=json_decode($m->history,true);
foreach ($cycles as &$state) {
    $state['started']=$midnight-3600;
    $state['belowSince']=$state['ended']=$midnight;
}
unset($state);
$m->history=json_encode($cycles);
$m->Tick();
check($m->tile['groups'][0]['items'][0]['end']==='00:00' && $m->tile['groups'][0]['items'][0]['duration']==='1:00:00',
    'Ein über Nacht laufendes Gerät mit Ende um Mitternacht zählt zum neuen Tag');
foreach ($cycles as &$state) {
    $state['belowSince']=$state['ended']=$midnight-1;
}
unset($state);
$m->history=json_encode($cycles);
$m->Tick();
$nightGroup=$m->tile['groups'][0];
$idle=$nightGroup['machines'][0];
check(!$nightGroup['items'] && $nightGroup['ok'] && $idle['phase']==='idle' && $idle['status']==='Nicht in Betrieb'
    && $idle['sourceID']===4 && count($out)===1,'Gerät bleibt am Folgetag mit Haken und ohne erneuten Versand sichtbar');
check(!array_intersect(['start','end','duration'],array_keys($idle)),'Keine Zeiten vom Vortag in der Detailansicht');
$m->ApplyChanges();
check($m->tile['groups'][0]===$nightGroup && count($out)===1,'Ruhezustand bleibt auch nach Übernehmen erhalten');
$values[4]=80;
$m->Tick();
check(!$m->tile['groups'][0]['items'] && $m->tile['groups'][0]['machines'][0]['phase']==='running','Neuer Lauf ersetzt automatisch die fertige Zeile');
$values[4]=0;
$m->Tick();
check(count($out)===2 && count($m->tile['groups'][0]['items'])===1 && $m->tile['groups'][0]['ok'],'Zweites Ende meldet erneut ohne Quittierung');

$exampleModule=new InfoCenter();
$exampleDefaults=(new ReflectionMethod(InfoCenter::class,'ruleDefaults'))->invoke($exampleModule);
$renderExample=new ReflectionMethod(InfoCenter::class,'renderOutput');
$examples=[];
$exampleRows=[
    ['Fenster','Tür-/Fensterkontakte','Obergeschoss\Ankleide\Fenster Ankleide\Status',true,[]],
    ['Haustüre','Tür-/Fensterkontakte','Erdgeschoss\Eingang\Schalter Haustüre\Status',true,[]],
    ['Batterie wechseln','Batterien','Aussen\Wetterstation\Batterie',15,['BatteryMode'=>'Prozent','Priority'=>'Warnung']],
    ['Batterie leer','Batterien','Aussen\Wetterstation\Batterie',3,['BatteryMode'=>'Prozent','Priority'=>'Alarm']],
    ['Wasser','Warnmeldungen','Keller\Wassersensor Waschmaschine\Wasser',true,['Priority'=>'Alarm','SensorKind'=>'Wasser']],
    ['Feuchtigkeit','Warnmeldungen','Erdgeschoss\Küche\Wassersensor Küche\Feuchtigkeit',true,['Priority'=>'Alarm','SensorKind'=>'Feuchtigkeit']],
    ['Warnmeldung','Warnmeldungen','Keller\Grundwasserpumpe\Alarm',true,['Priority'=>'Alarm'],'','Alarm'],
    ['Messwert','Warnmeldungen','Aussen\Aussentemperatur\Wert',24,['Op'=>'>','Limit'=>'23'],' °C'],
    ['Intervall','Intervallmeldungen','Dach\Solarleistung\Leistung',3400,['Op'=>'Intervall'],' W'],
    ['Fertigmelder','Fertigmelder','Keller\Waschmaschine\Power',1,['Finish'=>true,'Op'=>'<=','Limit'=>'5','Timing'=>['ready'=>true,'started'=>strtotime('17:00'),'ended'=>strtotime('18:42')]],' W'],
    ['Schalter','Schalter','Keller\Kellerlicht\Schalter',true,[]],
    ['Eigene Gruppe','Lüftung','Büro\Lüftungsanlage\Status',1,['Op'=>'=','Limit'=>'1'],'','Automatik']
];
foreach ($exampleRows as $case) {
    [$kind,$group,$path,$value,$changes]=$case;
    $fixture[9501]=['ObjectName'=>$path];
    $samples[9501]=['VariableType'=>is_bool($value)?0:1,'VariableUpdated'=>1,'VariablePresentation'=>['SUFFIX'=>$case[5]??'','OPTIONS'=>isset($case[6])?[['Value'=>$value,'Caption'=>$case[6]]]:[]]];
    $rule=$changes+['GroupName'=>$group,'Source'=>9501,'Op'=>'Ein']+$exampleDefaults;
    foreach (['Push'=>2,'LaMetric'=>-1,'Voice Monkey'=>-2,'E-Mail'=>-3,'SMS'=>-4,'Pushover'=>-5] as $channel=>$target) {
        $rule['Target']=$target;
        [, $body, $heading, $external]=$renderExample->invoke($exampleModule,$rule,$rule['Body'],$value,false);
        $examples[$kind][$channel]=match ($channel) {
            'Push'=>$heading."\n".$body,
            'E-Mail'=>$heading."\n".$external,
            default=>$external
        };
    }
}

check($examples['Fenster']['Voice Monkey']==='Das Fenster in der Ankleide wurde geöffnet.' && $examples['Haustüre']['LaMetric']==='Haustüre geöffnet','Kontaktnamen ohne technischen Schalterzusatz');
check($examples['Batterie wechseln']['Voice Monkey']==='Die Batterie der Wetterstation muss gewechselt werden.' && $examples['Batterie leer']['SMS']==='Wetterstation · Batterie leer (3 %)','Batterieansage und SMS mit Restladung');
check($examples['Wasser']['LaMetric']==='Waschmaschine · Wasser erkannt' && $examples['Feuchtigkeit']['Voice Monkey']==='Achtung! In der Küche wurde Feuchtigkeit erkannt.','Sensorstandort und kompakte Warnung');
check($examples['Warnmeldung']['Voice Monkey']==='Achtung! Die Grundwasserpumpe meldet einen Alarm.','Warnmeldung nach Assoziation');
check($examples['Messwert']['Voice Monkey']==='Die Aussentemperatur beträgt 24 Grad.' && $examples['Intervall']['Voice Monkey']==='Die aktuelle Solarleistung beträgt 3400 Watt.','Ausgeschriebene Einheiten und Artikel');
check($examples['Fertigmelder']['SMS']==='Waschmaschine fertig um 18:42 Uhr' && $examples['Fertigmelder']['LaMetric']==='Waschmaschine fertig','Fertigzeit in der SMS und Kurztext auf LaMetric');
check($examples['Schalter']['Voice Monkey']==='Das Kellerlicht wurde eingeschaltet.' && $examples['Eigene Gruppe']['SMS']==='Lueftungsanlage · Automatik','Schalter und eigene Gruppen');
foreach ($examples as $kind=>$channels) {
    check(count($channels)===6 && str_contains($channels['E-Mail'],'Standort · ') && str_contains($channels['E-Mail'],'Zeitpunkt · ') && !str_contains(implode('',$channels),'{'),'Vollständige Kanaltexte für '.$kind);
}
$rule['Title']='Mein Titel';
$rule['Body']='Mein Push';
$rule['DisplayText']='Meine Uhr';
$rule['SpeechText']='Meine Ansage';
$rule['MailText']='Meine Mail';
$rule['SMSText']='Meine SMS';
$rule['PushoverText']='Mein Pushover';
foreach ([2=>'Mein Push',-1=>'Meine Uhr',-2=>'Meine Ansage',-3=>'Meine Mail',-4=>'Meine SMS',-5=>'Mein Pushover'] as $target=>$expected) {
    $rule['Target']=$target;
    $rendered=$renderExample->invoke($exampleModule,$rule,$rule['Body'],1,false);
    check($rendered[$target===2?1:3]===$expected,'Eigener Text unverändert für Ziel '.$target);
}

$testProfiles['AlarmCodes']=['Associations'=>[['Value'=>'FF','Name'=>'NO ALARM'],['Value'=>'A3','Name'=>'ALARM VOLUME LEAKAGE']]];
$samples[9502]=['VariableType'=>3,'VariableUpdated'=>1,'VariableProfile'=>'AlarmCodes'];
$alarmRule=['Source'=>9502,'Enabled'=>true,'GroupName'=>'Warnmeldungen','Op'=>'!=','Limit'=>'NO ALARM','Priority'=>'Warnung','AutoPush'=>true];
foreach (['NO ALARM','FF'] as $limit) {
    $m=new InfoCenter();
    $out=[];
    $m->rules=[['Limit'=>$limit]+$alarmRule];
    $values[9502]='FF';
    $m->ApplyChanges();
    $m->Tick();
    check(!$out && $m->tile['groups'][0]['ok'],'Kein Alarm bei FF mit Grenzwert '.$limit);
    $values[9502]='A3';
    $m->Tick();
    $m->Tick();
    check(count($out)===1 && str_contains($out[0][2],'ALARM VOLUME LEAKAGE') && !$m->tile['groups'][0]['ok'],'Ein Alarm beim Wechsel auf A3 mit '.$limit);
    $values[9502]='FF';
    $m->Tick();
    check(count($out)===1 && $m->tile['groups'][0]['ok'],'Automatische Rückkehr zum Normalzustand '.$limit);
}
$samples[9502]=['VariableType'=>3,'VariableUpdated'=>1,'VariablePresentation'=>['OPTIONS'=>[['Value'=>'FF','Caption'=>'NO ALARM'],['Value'=>'A3','Caption'=>'FF']]]];
$compare=new ReflectionMethod(InfoCenter::class,'matches');
check($compare->invoke($m,['Op'=>'=']+$alarmRule,'FF'),'Textvergleich mit Beschriftung aus der Variablendarstellung');
check($compare->invoke($m,['Limit'=>'FF']+$alarmRule,'A3'),'Rohwert hat Vorrang vor gleicher Beschriftung');
check($compare->invoke($m,$alarmRule,'UNKNOWN'),'Unbekannter Code bleibt sichtbar');
$gate=new ReflectionMethod(InfoCenter::class,'conditionMet');
check($gate->invoke($m,['GateID'=>9502,'GateOp'=>'=','GateValue'=>'NO ALARM']),'Textassoziation auch in Zusatzbedingungen');

$testProfiles['Phases']=['Associations'=>[['Value'=>0,'Name'=>'Bereit'],['Value'=>3,'Name'=>'Fertig']]];
$samples[9510]=['VariableType'=>0,'VariableCustomPresentation'=>['OPTIONS'=>json_encode([
    ['Value'=>false,'Caption'=>'Offen'],['Value'=>true,'Caption'=>'Geschlossen']
])]];
$samples[9511]=['VariableType'=>1,'VariableCustomProfile'=>'Phases'];
$samples[9512]=['VariableType'=>2,'VariablePresentation'=>['INTERVALS_ACTIVE'=>true,'OPTIONS'=>'[]','INTERVALS'=>json_encode([
    ['IntervalMinValue'=>1.5,'IntervalMaxValue'=>3.5,'ConstantActive'=>true,'ConstantValue'=>'Normal'],
    ['IntervalMinValue'=>4,'IntervalMaxValue'=>6,'ConstantActive'=>false,'ConstantValue'=>'Inaktiv']
])]];
$samples[9513]=['VariableType'=>2,'VariablePresentation'=>['OPTIONS'=>[['Value'=>2.5,'Caption'=>'Mittel']]]];
$validateGate=new ReflectionMethod(InfoCenter::class,'conditionError');
foreach ([
    [9510,false,'=','Offen',true], [9510,true,'!=','Geschlossen',false], [9510,false,'=','0',true],
    [9511,3,'=','Fertig',true], [9511,0,'!=','Bereit',false], [9511,3,'>','2',true],
    [9512,2.5,'=','Normal',true], [9512,3.5,'Status 1.5','',true], [9512,1.5,'Status 1.5','',true],
    [9512,3.51,'Status 1.5','',false], [9512,2.5,'=','1,5',false], [9512,2.5,'<=','2,5',true],
    [9513,2.5,'=','Mittel',true], [9502,'FF','!=','NO ALARM',false]
] as [$id,$value,$op,$limit,$expected]) {
    $m=new InfoCenter();
    $out=[];
    $values[$id]=$value;
    $row=['GateID'=>$id,'GateOp'=>$op,'GateValue'=>$limit];
    $description=$id.' '.json_encode($value).' '.$op.' '.$limit;
    check($validateGate->invoke($m,$row)==='' && $gate->invoke($m,$row)===$expected,'Zusatzbedingung '.$description);
    $m->rules=[['Source'=>$id,'Op'=>$op,'Limit'=>$limit,'Body'=>'{wert} / {roh}']+$alarmRule];
    $m->ApplyChanges();
    $m->Tick();
    check($m->status===102 && count($out)===(int) $expected,'Melder '.$description);
    if ($id===9512 && $value===2.5 && $expected) {
        check(str_contains($out[0][2],'Normal / 2.5'),'Bereich und Rohwert in Nachricht');
    }
}
foreach ([['!=','Unbekannt'],['>','Normal'],['=','Inaktiv']] as [$op,$limit]) {
    $row=['GateID'=>9512,'GateOp'=>$op,'GateValue'=>$limit];
    check($validateGate->invoke($m,$row)!=='' && !$gate->invoke($m,$row),'Ungültiger Vergleich blockiert '.$op.' '.$limit);
}
check(editor(9512,'Status 1.5')['State']['options'][0]['caption']==='Normal (1.5 bis 3.5)','Beschrifteter Wertebereich im Editor');
check(editor(9510,'=')['Limit']['visible'],'Freier Vergleich für Schalter');

$m = new InfoCenter();
$m->rules = [['Op'=>'Status FF'] + $alarmRule];
$converted = json_decode($m->GetConfigurationForm(), true)['elements'][0]['values'][0];
check($converted['Op']==='=' && $converted['State']==='Status FF' && $converted['Limit']==='', 'Bisherige direkte Zustandswahl bleibt Gleich');
$converted['Op']='!=';
$fields = array_column(editorFields(json_decode($m->RuleEditor(json_encode($converted)), true)), null, 'name');
check(array_column($fields['Op']['options'],'caption')===['Gleich','Ungleich'] && $fields['State']['visible'] && !$fields['Limit']['visible']
    && $fields['State']['options'][0]['caption']==='NO ALARM (FF)', 'PontosBase mit getrenntem Vergleich und Zustand');
$gateRow=['GateID'=>9502,'GateOp'=>'!=','GateState'=>'Status FF','GateValue'=>''];
$GateRows=$gateRow;
$fields2=array_column(eval($list['form']),null,'name');
check($fields2['GateOp']['options']===$fields['Op']['options'] && $fields2['GateState']['options']===$fields['State']['options']
    && !$fields2['GateValue']['visible'], 'Zusatzbedingung mit gleicher Auswahl');
$runEditor($list['onEdit'],['GateRows'=>[$gateRow]]);
check(array_column($open(['GateRows'=>[$gateRow]])['GatePanel']['items'],null,'name')['GateRows']['values']==[$gateRow], 'Ungleich samt Zustand in Zusatzbedingung gespeichert');
foreach ([[9502,'Status FF','FF','A3'],[9510,'Aus',false,true],[9511,'Status 3',3,0],[9512,'Status 1.5',2.5,4.1]] as [$id,$state,$same,$different]) {
    foreach (['=','!='] as $op) {
        $m = new InfoCenter();
        $out=[];
        $m->rules=[['Source'=>$id,'Op'=>$op,'State'=>$state,'Limit'=>'veraltet']+$alarmRule];
        $values[$id]=$op==='!=' ? $same : $different;
        $g=['GateID'=>$id,'GateOp'=>$op,'GateState'=>$state,'GateValue'=>'veraltet'];
        $m->ApplyChanges();
        $m->Tick();
        check($m->status===102 && !$out && !$gate->invoke($m,$g),'Inaktiv für '.$op.' '.$state);
        $values[$id]=$op==='!=' ? $different : $same;
        $m->Tick();
        check(count($out)===1 && $gate->invoke($m,$g),'Aktiv für '.$op.' '.$state);
    }
}
$m->GateComparisonChanged(9511,'!=','');
check($m->fields['GateValueVisible'] && $m->fields['GateStateVisible'],'Freier Wert trotz Zustandsliste');
$m->GateComparisonChanged(9511,'<','Status 3');
check($m->fields['GateValueVisible'] && !$m->fields['GateStateVisible'],'Grenzwert ohne Zustandsliste');
$m->UpdatePreview(json_encode(['_field'=>'Op','Source'=>9511,'Op'=>'>','State'=>'Status 3']));
check(!$m->fields['StateVisible'] && $m->fields['LimitVisible'],'Numerischer Vergleich zeigt Grenzwert');
$m->UpdatePreview(json_encode(['_field'=>'State','Source'=>9511,'Op'=>'!=','State'=>'Status 3']));
check($m->fields['StateVisible'] && !$m->fields['LimitVisible'],'Ungleich mit Zustand ohne Grenzwert');

// Existing sensor rows and warnings must share a tile even before the form is saved.
$merge=new InfoCenter();
$oldSensor=['Source'=>302,'Enabled'=>true,'GroupName'=>'Sensoren','SensorKind'=>'Wasser',
    'Priority'=>'Alarm','Op'=>'=','State'=>'Ein','AutoPush'=>true,'Body'=>'Wasser im Keller',
    'DisplayText'=>'Mein Text','DisplayIcon'=>'custom','DisplayIconID'=>'i34',
    'GateRows'=>'[{"GateID":4,"GateOp":">","GateValue":"2"}]'];
$merge->rules=[$oldSensor,
    ['Source'=>303,'Enabled'=>true,'GroupName'=>'Warnmeldungen','Op'=>'Ein','AutoPush'=>false],
    ['Source'=>304,'Enabled'=>false,'GroupName'=>'Sensoren','SensorKind'=>'Feuchtigkeit','Op'=>'Ein'],
    ['Source'=>305,'Enabled'=>false,'GroupName'=>'Eigene Gruppe','CustomGroup'=>'Sensoren','Op'=>'Status 1'],
    ['Source'=>306,'Enabled'=>false,'GroupName'=>'Wassersensoren','Op'=>'Status 1'],
    ['Source'=>301,'Enabled'=>false,'GroupName'=>'Feuchtigkeit','Op'=>'Status 1']];
$values[4]=3;
$values[302]=$values[303]=true;
$out=[];
$merge->ApplyChanges();
$merge->Tick();
$merged=$merge->tile['groups'];
check(count($merged)===1 && $merged[0]['name']==='Warnmeldungen' && $merged[0]['total']===2
    && count($merged[0]['items'])===2 && !$merged[0]['ok'],'Alte Sensoren und Warnmeldungen sofort in einer Kachelgruppe');
check(count($out)===1 && $out[0][2]==='Wasser im Keller','Eigener Text und Versandziele bleiben erhalten');
$mergedList=json_decode($merge->GetConfigurationForm(),true)['elements'][0];
$rows=$mergedList['values'];
check(!$mergedList['loadValuesFromConfiguration'] && !array_diff_assoc(['GroupName'=>'Warnmeldungen']+array_diff_key($oldSensor,['GateRows'=>1]),$rows[0]) && $rows[0]['GateRows']===json_decode($oldSensor['GateRows'],true),
    'Übernahme ändert nur die Gruppe und erhält Zusatzbedingungen, Texte und Icon');
check(!$rows[2]['Enabled'] && $rows[2]['GroupName']==='Warnmeldungen' && $rows[2]['SensorKind']==='Feuchtigkeit',
    'Deaktivierter Sensor bleibt deaktiviert');
check($rows[3]['GroupName']==='Eigene Gruppe' && $rows[3]['CustomGroup']==='Sensoren','Gleichnamige eigene Gruppe bleibt bestehen');
check($rows[4]['SensorKind']==='Wasser' && $rows[5]['SensorKind']==='Feuchtigkeit' && $rows[4]['GroupName']==='Warnmeldungen'
    && $rows[5]['GroupName']==='Warnmeldungen','Frühere Wassergruppen erhalten ihren Sensortyp');
$mergedEditor=array_column(editorFields(json_decode($merge->RuleEditor(json_encode($oldSensor)),true)),null,'name');
check($mergedEditor['SensorKind']['visible'] && !in_array('Sensoren',array_column($mergedEditor['GroupName']['options'],'value'),true),
    'Editor führt die frühere Gruppe nicht wieder ein');
$merge->rules=$rows;
$merge->ApplyChanges();
$merge->Tick();
check(count($out)===1,'Speichern der übernommenen Melder sendet keinen zweiten Alarm');
$values[302]=$values[303]=false;
$merge->Tick();
check($merge->tile['groups'][0]['ok'] && $merge->tile['groups'][0]['summary']==='Keine aktiven Warnmeldungen','Gemeinsamer Normalzustand nach Entwarnung');
$values[302]=true;
$merge->Tick();
check(count($out)===2,'Neuer Wasseralarm nach Entwarnung wird zugestellt');



$discovery=new OutputTest();
$discovery->targets=[];
$discovery->mailTargets=[];
$smsInstances=[93,94];
$lists=static function() use ($discovery) {
    $panels=json_decode($discovery->GetConfigurationForm(),true,512,JSON_THROW_ON_ERROR)['elements'][3]['items'];
    return array_map(static fn($i)=>$panels[$i]['items'][0], [1,4,5]);
};
foreach ($lists() as $index=>$list) {
    $kind=['Visu','Mail','SMS'][$index];
    check(!$list['add'] && !$list['delete'] && !$list['loadValuesFromConfiguration']
        && array_column($list['values'],$kind.'ID')===[[2,3],[91,92],[93,94]][$index]
        && !array_filter(array_column($list['values'],'Selected')), $kind.' automatisch erkannt und anfangs ausgeschaltet');
}
$discovery->targets=[['VisuID'=>2],['VisuID'=>3,'Selected'=>false],['VisuID'=>99]];
$discovery->mailTargets=[['MailID'=>91],['MailID'=>95,'Selected'=>true]];
$discovery->limits['SMSInstance']=93;
$discovery->settings['SMSRecipients']=json_encode([['Number'=>'+41790000001','Recipient'=>'A']]);
$discovery->rules=[$one];
[$vis,$smtp,$sms]=$lists();
check(array_column($vis['values'],'Selected')===[true,false,true] && $vis['values'][2]['VisuName']==='Nicht verfügbar','Alte Push-Auswahl und fehlende Visualisierung');
check($smtp['values'][2]['MailName']==='Nicht verfügbar' && $smtp['values'][0]['Selected'],'Entfernte SMTP-Instanz und bisherige Auswahl');
check(array_column($sms['values'],'Selected')===[true,false] && json_decode($discovery->GetConfigurationForm(),true)['elements'][0]['values'][0]['SMSGateway']===93,'Alte SMS-Instanz bleibt für den Melder ausgewählt');
$discovery->targets=[['VisuID'=>2,'Selected'=>false],['VisuID'=>3,'Selected'=>true]];
$discovery->settings['SMSTargets']=json_encode([['SMSID'=>93,'Selected'=>true],['SMSID'=>94,'Selected'=>true]]);
$smsOut=$out=[];
$values[1]=true;
$discovery->TestChannel('SMS',json_encode(['SMSGateway'=>0]+$one));
check(!$smsOut,'Keine automatische Mehrfachsendung bei zwei SMS-Instanzen');
$discovery->TestChannel('SMS',json_encode(['SMSGateway'=>94]+$one));
check(count($smsOut)===1 && $smsOut[0][0]===94,'Test nur über die gewählte zweite SMS-Instanz');
$discovery->TestChannel('Push',json_encode($one));
check(count($out)===1 && $out[0][0]===3,'Push-Test nur an aktive Visualisierung');
$discovery->rules=[['AutoPush'=>true,'SMSGateway'=>93]+$one];
$discovery->ApplyChanges();
$discovery->Tick();
check(count($smsOut)===2 && $smsOut[1][0]===93 && count($out)===2 && $out[1][0]===3,'Automatischer Versand je einmal an aktive Visu und gewählte SMS-Instanz');
$smsInstances=[94];
check($lists()[2]['values'][1]['SMSName']==='Nicht verfügbar','Gelöschte SMS-Instanz sichtbar');
$discovery->settings['SMSTargets']=json_encode([['SMSID'=>93,'Selected'=>false],['SMSID'=>94,'Selected'=>true]]);
$discovery->TestChannel('SMS',json_encode(['SMSGateway'=>93]+$one));
check(count($smsOut)===2,'Kein Ausweichen auf eine andere SMS-Instanz');
$discovery->settings['SMSTargets']=json_encode([['SMSID'=>94,'Selected'=>false]]);
$discovery->TestChannel('SMS',json_encode($one));
check(count($smsOut)===2,'Abwahl aller Instanzen bleibt wirksam');

$push=new InfoCenter();
$push->targets=[['VisuID'=>2],['VisuID'=>3]];
$alarmButton=['Enabled'=>true,'Source'=>1,'AutoPush'=>true,'GroupName'=>'Warnmeldungen',
    'DeviceLabel'=>'Quittiertaster am Wasseralarmgerät','Body'=>'{meldung}','Priority'=>'Info',
    'Title'=>'Symcon','State'=>'Ein','Op'=>'=','Clear'=>'Quittiertaster losgelassen'];
$push->rules=[$alarmButton];
$out=[];
$values[1]=false;
$push->ApplyChanges();
$values[1]=true;
$push->MessageSink(0,1,VM_UPDATE,[true,true]);
check(count($out)===2 && array_column($out,1)===array_fill(0,2,'Info – Wasseralarmgerät'),
    'Kurzer Titel bei Tastendruck an Kachel und WebFront');
check(array_column($out,2)===array_fill(0,2,'Quittiertaster am Wasseralarmgerät betätigt.'),
    'Vollständige Tasterbezeichnung im Push-Text');
$push->TestChannel('Push',json_encode(['Body'=>'Eigener Text']+$alarmButton));
check($out[2][1]==='TEST – Wasseralarmgerät' && $out[2][2]==='Eigener Text','Test-Push mit unverändertem eigenem Text');
// Manually advance the delivery timer to simulate overlapping channel requests and short pulses.
class QueueTest extends OutputTest {
    public array $errors=[];
    public $whileSending;
    function LogMessage($text,$level) { $this->errors[]=$text; }
    protected function sendJSON(string $url,array $headers,array $payload): array {
        if ($callback=$this->whileSending) {
            $this->whileSending=null;
            $callback();
        }
        return parent::sendJSON($url,$headers,$payload);
    }
}
$q=new QueueTest();
$q->autoDrain=false;
$q->settings=['VoiceURL'=>'https://api-v3.voicemonkey.io/announce','VoiceToken'=>'queue-secret',
    'VoiceSpeakers'=>json_encode([['DeviceID'=>'kitchen','Speaker'=>'Küche']])];
$voiceRule=['Source'=>5,'Enabled'=>true,'AutoPush'=>false,'ToVoiceMonkey'=>true,'VoiceTarget1'=>'kitchen'];
$q->rules=[$voiceRule,$alarmButton];
$values[1]=false;
$values[5]=true;
$out=[];
$q->ApplyChanges();
$q->Tick();
check(!$q->requests && !$out && $q->deliveryTimer===100 && count(json_decode($q->outbox,true))===1,'Auswertung stellt nur den Versandauftrag ein');
check(!str_contains($q->outbox,'queue-secret'),'Keine Zugangsdaten aus den Kanaleinstellungen in der Warteschlange');
$q->whileSending=static function () use ($q) {
    global $values,$locks,$out;
    check(!isset($locks['InfoCenter.10']),'Keine Auswertungssperre während der Sprachausgabe');
    foreach ([true,false,true,false] as $press) {
        $values[1]=$press;
        $q->MessageSink(0,1,VM_UPDATE,[$press,true]);
    }
    $q->DeliverNext();
    check(!$out && count(json_decode($q->outbox,true))===4,'Zwei kurze Tastendrücke während Voice Monkey, kein paralleler Versand');
};
$q->DeliverNext();
check(count($q->requests)===1 && !$q->errors,'Erster Versand abgeschlossen');
$q->ApplyChanges();
check($q->deliveryTimer===100,'Wartende Aufträge aktivieren den Versandtimer nach Übernahme');
for ($i=0;$i<4;$i++) $q->DeliverNext();
check(array_column($out,2)===array_merge(...array_fill(0,2,['Quittiertaster am Wasseralarmgerät betätigt.','Quittiertaster losgelassen'])),'Tastendruck und Entwarnung in Eingangsreihenfolge mit ursprünglichem Text');
check(!$locks && $q->outbox==='[]' && !$q->deliveryTimer,'Leere Warteschlange stoppt den Timer und gibt die Sperren frei');
$values[1]=true;
$q->Tick();
$q->rules=[$voiceRule];
$q->ApplyChanges();
$q->DeliverNext();
check(count($out)===4,'Kein Versand nach Entfernen des Melders');
$q->rules=[$voiceRule,$alarmButton];
$q->history='{}';
$q->ApplyChanges();
$q->accept=false;
$q->Tick();
$q->DeliverNext();
$q->DeliverNext();
$q->Tick();
check(count($q->errors)===1 && count($out)===5 && $q->outbox==='[]','Ausfall eines Kanals blockiert keine weiteren Aufträge');
$pending=json_decode($q->history,true);
foreach ($pending as &$state) if (isset($state['retry'])) $state['retry']=time()-1;
unset($state);
$q->history=json_encode($pending);
$q->accept=true;
$q->Tick();
$q->DeliverNext();
check(count($q->requests)===3 && count($out)===5,'Nur fehlgeschlagenes Ziel nach Wartezeit erneut versenden');
$q->rules=[['GateID'=>5,'GateOp'=>'Ein']+$alarmButton];
$q->ApplyChanges();
$q->Tick();
check($q->outbox!=='[]','Versand bei erfüllter Bedingung vorgemerkt');
$values[5]=false;
$q->DeliverNext();
check(count($out)===5 && $q->outbox==='[]','Zusatzbedingung vor Versand nochmals prüfen');

// Pushover: only simulated HTTPS calls, including the unsaved global and per-channel dialogs.
function PZST_CheckPushover(int $id,bool $send,string $token,string $user): string {
    return $GLOBALS['editorModule']->CheckPushover($send,$token,$user);
}
$previousModule=$editorModule;
$editorModule=new class extends SpeakerTest {
    public array $errors=[];
    function LogMessage($text,$level) { $this->errors[]=$text; }
};
$po=$editorModule;
$po->targets=[];
$po->reply=['status'=>1];
$poInputs=['PushoverToken'=>str_repeat('aB1',10),'PushoverUser'=>str_repeat('Cd2',10)];
$poForm=json_decode($po->GetConfigurationForm(),true)['elements'][3]['items'][6]['items'];
check($poForm[1]['type']==='PasswordTextBox' && $poForm[2]['type']==='List' && !$poForm[2]['columns'][1]['visible'] && $poForm[2]['form'][1]['type']==='PasswordTextBox','Pushover-Konten mit verdeckten Schlüsseln');
$poDraft=['PushoverAccounts'=>['UserKey'=>$poInputs['PushoverUser']],'PushoverToken'=>$poInputs['PushoverToken']];
$poButtons=$poForm[3]['items'];
check(str_contains($runEditor($poButtons[0]['onClick'],$poDraft),'gültig') &&
    $po->requests[0]===['https://api.pushover.net/1/users/validate.json',['Content-Type: application/json'],
    ['token'=>$poInputs['PushoverToken'],'user'=>$poInputs['PushoverUser']]],'Globale Pushover-Prüfung ohne Versand vor Übernehmen');
check(str_contains($runEditor($poButtons[1]['onClick'],$poDraft),'angenommen') &&
    $po->requests[1][0]==='https://api.pushover.net/1/messages.json' && $po->requests[1][2]['priority']===0,'Globale Testnachricht vor Übernehmen');
check(str_contains($po->CheckPushover(false,'bad','invalid'),'30') && count($po->requests)===2,'Ungültige Schlüssel lokal abweisen');
$po->settings=$poInputs;
$po->requests=[];
$poRule=['Enabled'=>true,'Source'=>1,'Op'=>'Ein','AutoPush'=>false,'ToPushover'=>true,
    'PushoverTitle'=>'Zuhause','PushoverText'=>'Tür {wert}','PushoverClear'=>'Tür wieder zu','PushoverSound'=>'siren','PushoverPriority'=>1];
$values[1]=true;
$po->rules=[$poRule];
$legacyForm=json_decode($po->GetConfigurationForm(),true);
$poRule=$legacyForm['elements'][0]['values'][0];
$previous=$legacyForm['elements'][3]['items'][6]['items'][2]['values'][0];
check($previous['AccountName']==='Bisheriges Konto' && !str_contains(json_encode($legacyForm),$poInputs['PushoverUser']),'Bisheriges Konto ohne Klartext in der Formularbeschreibung');
$po->rules=[];
$poDialog=$open($poRule);
check($poDialog['ChannelPushover']['visible'] && $poDialog['ChannelPushover']['caption']==='Pushover · Aktiv · 1 Empfänger' &&
    str_contains($poDialog['PreviewPushover']['caption'],'Tür Ein') && str_contains($poDialog['ClearPreviewPushover']['caption'],'Tür wieder zu'),'Pushover mit Live-Vorschau und Entwarnung ohne Visu');
$runEditor($poDialog['PushoverText']['onChange'],['PushoverText'=>'Neu {wert}']);
check(str_contains($po->fields['PreviewPushover'],'Neu Ein'),'Aktuelle Pushover-Eingabe in der Vorschau');
$poResult=$runEditor($poDialog['TestPushover']['onClick'],['PushoverTitle'=>'Testtitel','PushoverText'=>'Neu {wert}','PushoverSound'=>'bike','PushoverPriority'=>0,'AutoPush'=>true]);
$sent=$po->requests[0][2];
check(str_contains($poResult,'angenommen') && $sent['title']==='TEST – Testtitel' && $sent['message']==='Neu Ein' &&
    $sent['sound']==='bike' && $sent['priority']===0 && !$po->rules,'Nur Pushover mit ungespeicherten Einstellungen testen');
$po->TestChannel('Pushover',json_encode(['PushoverText'=>str_repeat('ü',1030),'PushoverTitle'=>str_repeat('a',300),'PushoverPriority'=>-1]+$poRule));
$sent=$po->requests[1][2];
check($sent['title']==='TEST – '.str_repeat('a',243) && $sent['message']===str_repeat('ü',1024) && !isset($sent['sound']),'UTF-8-Limits und leise Priorität');
$po->rules=[$poRule];
$po->autoDrain=false;
$po->ApplyChanges();
$po->Tick();
$po->Tick();
$poList=json_decode($po->GetConfigurationForm(),true)['elements'][0]['values'][0];
check($poList['ChannelPreview']==='Pushover' && $poList['MessagePreview']==='Tür Ein','Pushover in der Melderliste');
check($po->status===102 && count(json_decode($po->outbox,true))===1 && !str_contains($po->outbox,$poInputs['PushoverUser']) &&
    !str_contains($po->outbox,$poInputs['PushoverToken']),'Pushover ohne Duplikate oder Schlüssel in der Warteschlange');
$po->DeliverNext();
$sent=$po->requests[2][2];
check($sent['message']==='Tür Ein' && $sent['priority']===1 && $sent['sound']==='siren','Automatischer Pushover-Versand mit Priorität und Ton');
$values[1]=false;
$po->Tick();
$po->DeliverNext();
$sent=$po->requests[3][2];
check($sent['title']==='Entwarnung – Zuhause' && $sent['message']==='Tür wieder zu' && $sent['priority']===0 && !isset($sent['sound']),'Pushover-Entwarnung ohne erhöhte Priorität und Alarmton');
$values[1]=true;
$po->Tick();
$po->settings['PushoverUser']=str_repeat('z',30);
$po->DeliverNext();
check(count($po->requests)===4,'Kein wartender Auftrag an einen neu gewählten Empfänger');
unset($po->rules[0]['PushoverSelection']);
$po->reply=['status'=>0,'errors'=>[$poInputs['PushoverToken']]];
$values[1]=false;
$po->ApplyChanges();
$po->Tick();
check($po->outbox==='[]','Neuer Empfänger erhält keine alte Entwarnung');
$values[1]=true;
$po->Tick();
$po->DeliverNext();
$po->Tick();
check($po->errors && !str_contains(json_encode($po->errors),$poInputs['PushoverToken']) && !str_contains($po->history,'retry') && $po->outbox==='[]','API-Ablehnung ohne Schlüssel im Log oder automatische Wiederholung');
$values[1]=false;
$po->Tick();
check($po->outbox==='[]','Keine Entwarnung für abgelehnte Pushover-Nachricht');
function PZST_PushoverChanged(int $id,string $targets): void {
    $GLOBALS['editorModule']->PushoverChanged($targets);
}
$po->reply=['status'=>1];
$po->settings=$poInputs;
$values[1]=true;
$secondUser=str_repeat('Q3G',10);
$account2=['AccountName'=>'Familie','UserKey'=>$secondUser];
$po->settings['PushoverAccounts']=json_encode([$previous,$account2]);
$po->requests=[];
$po->history='{}';
$po->rules=[$poRule];
$po->ApplyChanges();
$po->Tick();
$po->DeliverNext();
check(count($po->requests)===1 && $po->requests[0][2]['user']===$poInputs['PushoverUser'],'Zusätzliches Konto erweitert den bisherigen Empfängerkreis nicht');
$po->requests=[];
$dialog=$open($poRule);
$choices=$dialog['PushoverChoices']['items'];
check(array_column($choices,'value')===[true,false] && array_column($choices,'caption')===['Bisheriges Konto','Familie'],'Konten namentlich am Melder auswählen');
check(!str_contains(json_encode($dialog),$secondUser),'Keine Empfängerschlüssel in den Melder-Skripten');
$firstName=$choices[0]['name'];
$secondName=$choices[1]['name'];
$runEditor($choices[1]['onChange'],[$firstName=>true,$secondName=>true]);
check($po->fields['ChannelPushover']==='Pushover · Aktiv · 2 Empfänger','Pushover-Überschrift zählt die Auswahl');
$both=['PushoverSelection'=>$po->fields['PushoverSelection']]+$poRule;
$runEditor($dialog['TestPushover']['onClick'],[$firstName=>false,$secondName=>true]);
check(count($po->requests)===1 && $po->requests[0][2]['user']===$secondUser,'Test vor Übernehmen nur an aktuell gewähltes Konto');
$none=$runEditor($dialog['TestPushover']['onClick'],[$firstName=>false,$secondName=>false]);
check(count($po->requests)===1 && str_contains($none,'auswählen'),'Keine Auswahl sendet nichts');
$po->rules=[$both];
$po->ApplyChanges();
$po->Tick();
$po->DeliverNext();
check(count($po->requests)===2 && $po->requests[1][2]['user']===$secondUser && $po->outbox==='[]','Nur neu gewähltes Konto erhält aktive Meldung');
$account2['AccountName']='Haus';
$po->settings['PushoverAccounts']=json_encode([$account2,$previous]);
$po->ApplyChanges();
$po->Tick();
check($po->outbox==='[]' && $open($both)['PushoverChoices']['items'][0]['value'],'Umbenennen und Sortieren behalten Zuordnung und Versandstatus');
$values[1]=false;
$po->Tick();
check(count(json_decode($po->outbox,true))===2,'Separate Entwarnung je Konto');
$po->settings['PushoverAccounts']=json_encode([['UserKey'=>str_repeat('N',30)]+$account2,$previous]);
$po->ApplyChanges();
$po->DeliverNext();
$po->DeliverNext();
check(count($po->requests)===3 && $po->requests[2][2]['user']===$poInputs['PushoverUser'] && $po->status===201,'Schlüsselwechsel stoppt nur das betroffene Ziel');
$po->settings['PushoverAccounts']=json_encode([$account2,$account2,['AccountName'=>'Test','UserKey'=>'invalid']]);
$errors=json_decode($po->GetConfigurationForm(),true)['actions'][0]['caption'];
check(str_contains($errors,'bereits vorhanden') && str_contains($errors,'Group Key') && !str_contains($errors,$secondUser),'Doppelte und ungültige Konten ohne Ausgabe der Schlüssel melden');
$po->settings['PushoverAccounts']='[]';
$po->ApplyChanges();
check($po->status===201 && !$open(['Source'=>1,'AutoPush'=>false])['ChannelPushover']['visible'],'Leere Kontoliste stellt gelöschten Altbestand nicht wieder her');
$values[1]=true;
$editorModule=$previousModule;

// Exercise the real response parser with an offline HTTP transport.
function PZST_RefreshVoiceQuota(int $id,string $url,string $token): string {
    return $GLOBALS['vmQuota']->RefreshVoiceQuota($url,$token);
}
$vmQuota=new class extends InfoCenter {
    public array $calls=[], $usage=[];
    public string $token='saved-secret';
    function ReadPropertyString($k) {
        if ($k==='VoiceURL') return 'https://api-v3.voicemonkey.io/announce';
        return $k==='VoiceToken' ? $this->token : parent::ReadPropertyString($k);
    }
    protected function httpResponse(string $url,array $headers,array $payload): array {
        $this->calls[]=[$url,$headers,$payload];
        return str_ends_with($url,'/announce') ? [200,'{"success":true}',[]] : $this->usage;
    }
};
$vmItems=static fn()=>json_decode($vmQuota->GetConfigurationForm(),true)['elements'][3]['items'][3]['items'];
$vmButton=$vmItems()[10]['onClick'];
$vmInputs=['VoiceURL'=>$vmQuota->ReadPropertyString('VoiceURL'),'VoiceToken'=>$vmQuota->token];
check(!$vmQuota->calls && str_contains($vmItems()[9]['caption'],'Noch keine Daten'),'Voice Monkey ohne Kontingentabfrage beim Öffnen');
$vmReset=time()+86400;
$vmUsage=['limit'=>15000,'used'=>9,'remaining'=>14991,'periodEnd'=>gmdate('Y-m-d\TH:i:s.000\Z',$vmReset),'history'=>['private-history']];
$vmResponse=static fn($data)=>[200,json_encode(['success'=>true,'data'=>$data]),[]];
$vmQuota->usage=$vmResponse($vmUsage);
check($runEditor($vmButton,$vmInputs)==='' && count($vmQuota->calls)===1
    && $vmQuota->calls[0][0]==='https://api-v3.voicemonkey.io/usage' && !$vmQuota->calls[0][2]
    && in_array('Authorization: Bearer saved-secret',$vmQuota->calls[0][1]),'Voice Monkey Usage mit Bearer ohne Lautsprecher');
$vmText=$vmItems()[9]['caption'];
check(str_contains($vmText,'14.991') && str_contains($vmText,'9 (0,06 %)') && str_contains($vmText,date('d.m.Y H:i',$vmReset))
    && !str_contains($vmQuota->voiceQuota,'private-history') && !str_contains($vmQuota->voiceQuota,'saved-secret'),'Voice Monkey Monatswerte ohne Token und Verlauf');
$vmKnown=$vmQuota->voiceQuota;
$vmQuota->usage=$vmResponse(['limit'=>null,'remaining'=>null]+$vmUsage);
check($runEditor($vmButton,['VoiceToken'=>'draft']+$vmInputs)==='' && $vmKnown===$vmQuota->voiceQuota
    && str_contains($vmQuota->fields['VoiceQuotaInfo'],'Unbegrenzt') && in_array('Authorization: Bearer draft',$vmQuota->calls[1][1]),'Voice Monkey unbegrenzte Vorschau ohne Überschreiben');
$vmDraft=json_encode(['url'=>$vmInputs['VoiceURL'],'key'=>$vmQuota->token,'device'=>'office']);
check(str_contains($vmQuota->TestOutput(true,$vmDraft),'erfolgreich') && count($vmQuota->calls)===4
    && str_contains($vmItems()[9]['caption'],'Unbegrenzt'),'Voice Monkey aktualisiert nach Testansage einmal');
$vmKnown=$vmQuota->voiceQuota;
$vmQuota->usage=[503,'',[]];
check(str_contains($vmQuota->TestOutput(true,$vmDraft),'erfolgreich') && count($vmQuota->calls)===6
    && $vmKnown===$vmQuota->voiceQuota,'Voice Monkey Abfragefehler wiederholt keine Ansage');
$vmQuota->usage=$vmResponse(['remaining'=>3]+$vmUsage);
check($runEditor($vmButton,$vmInputs)!=='' && $vmQuota->voiceQuota===$vmKnown,'Voice Monkey widersprüchliche Daten ablehnen');
check(!str_contains($vmItems()[9]['caption'],'Tarif ·'),'Voice Monkey ohne Tarif zeigt weiterhin nur das Kontingent');
foreach (['free'=>'Free','hobby'=>'Hobby','ultimate'=>'Ultimate','legacyFree'=>'Legacy Free',
    'legacyPro'=>'Legacy Pro','legacyPaddlePro'=>'Legacy Pro (Paddle)','legacyPremium'=>'Legacy Premium','futurePlan'=>'futurePlan'] as $planKey=>$planName) {
    $vmQuota->usage=$vmResponse(['plan'=>$planKey]+$vmUsage);
    $vmQuota->calls=[];
    check($runEditor($vmButton,$vmInputs)==='' && count($vmQuota->calls)===1
        && str_starts_with($vmQuota->fields['VoiceQuotaInfo'],'Tarif · '.$planName.PHP_EOL.'Monatskontingent')
        && $vmItems()[9]['caption']===$vmQuota->fields['VoiceQuotaInfo'],'Voice Monkey Tarif aus Usage · '.$planName);
}
$vmQuota->usage=$vmResponse(['plan'=>'legacyFree','limit'=>25000,'remaining'=>24991]+$vmUsage);
check(str_contains($vmQuota->TestOutput(true,$vmDraft),'erfolgreich')
    && str_contains($vmItems()[9]['caption'],'Legacy Free'.PHP_EOL.'Monatskontingent · 25.000'),'Voice Monkey Tarif nach Ansage aktualisieren');
$vmQuota->token='changed';
check(str_contains($vmItems()[9]['caption'],'Noch keine Daten'),'Voice Monkey Kontingent nach Tokenwechsel ausblenden');

function PZST_RefreshPushoverQuota(int $id,string $token): string {
    return $GLOBALS['quotaModule']->RefreshPushoverQuota($token);
}
$quotaModule=new class extends InfoCenter {
    public string $token='', $accounts='';
    public array $response=[], $calls=[];
    function ReadPropertyString($k) {
        if ($k==='PushoverAccounts') return $this->accounts;
        return $k==='PushoverToken' ? $this->token : parent::ReadPropertyString($k);
    }
    protected function httpResponse(string $url,array $headers,array $payload): array {
        $this->calls[]=[$url,$payload];
        return $this->response;
    }
};
$quotaModule->token=$poInputs['PushoverToken'];
$quotaItems=static fn()=>json_decode($quotaModule->GetConfigurationForm(),true)['elements'][3]['items'][6]['items'];
$quotaButton=$quotaItems()[7]['onClick'];
check(!$quotaModule->calls && str_contains($quotaItems()[6]['caption'],'Noch keine Daten'),'Kontingentanzeige ohne Anfrage beim Öffnen');
check(str_contains($runEditor($quotaButton,['PushoverToken'=>'falsch']),'Token') && !$quotaModule->calls,'Ungültiger Token ohne Anfrage');
$reset=time()+86400;
$quotaModule->response=[200,json_encode(['limit'=>10000,'remaining'=>8746,'reset'=>$reset,'status'=>1]),[]];
check($runEditor($quotaButton,$poInputs)==='' && $quotaModule->calls===[['https://api.pushover.net/1/apps/limits.json?token='.$quotaModule->token,[]]],'Kontingent per GET ohne Empfänger oder Versand');
$quotaText=$quotaModule->fields['PushoverQuotaInfo'];
check(str_contains($quotaText,'10.000') && str_contains($quotaText,'1.254 (12,54 %)') && str_contains($quotaText,'8.746') &&
    str_contains($quotaText,date('d.m.Y H:i',$reset)) && $quotaItems()[6]['caption']===$quotaText,'Kontingent, Verbrauch, Rest, Anteil und Rücksetzung im Formular');
$known=$quotaModule->quota;
check(!str_contains($known,$quotaModule->token),'Kontingent speichert keinen API Token im Klartext');
$quotaModule->response=[200,json_encode(['limit'=>25,'remaining'=>25,'reset'=>$reset]),[]];
$draftToken=str_repeat('D',30);
check($runEditor($quotaButton,['PushoverToken'=>$draftToken])==='' && str_ends_with($quotaModule->calls[1][0],$draftToken)
    && $quotaModule->quota===$known && str_contains($quotaModule->fields['PushoverQuotaInfo'],'0,00 %'),'Ungespeicherter Token überschreibt die gespeicherten Statistiken nicht');
$quotaModule->response=[401,'{}',[]];
$failed=$runEditor($quotaButton,$poInputs);
check($failed!=='' && !str_contains($failed,$quotaModule->token) && $quotaModule->quota===$known,'Fehlgeschlagene Abfrage ohne Schlüssel oder Datenverlust');
$quotaModule->response=[200,json_encode(['limit'=>0,'remaining'=>50,'reset'=>$reset]),[]];
check($runEditor($quotaButton,$poInputs)!=='' && $quotaModule->quota===$known,'Ungültige Kontingentwerte abweisen');
$quotaHeaders=["x-limit-app-limit: 10000\r\n","X-Limit-App-Remaining: 8745\r\n","X-Limit-App-Reset: $reset\r\n"];
$quotaModule->response=[200,'{"status":1}',$quotaHeaders];
$quotaModule->targets=[];
$quotaModule->accounts=json_encode([['AccountName'=>'Test','UserKey'=>$poInputs['PushoverUser']]]);
$values[1]=true;
$quotaModule->rules=[['Source'=>1,'Op'=>'Ein','Enabled'=>true,'ToPushover'=>true,'AutoPush'=>false,
    'PushoverSelection'=>json_encode(['p'.hash('sha256',$poInputs['PushoverUser'])])]];
$quotaModule->rules[0]['GroupName']='Warnmeldungen';
$quotaModule->ApplyChanges();
$before=count($quotaModule->calls);
$quotaModule->Tick();
check(count($quotaModule->calls)===$before+1 && str_contains($quotaModule->fields['PushoverQuotaInfo'],'8.745'),'Automatischer Versand liest Kontingent aus Headern ohne Zusatzanfrage');
$known=$quotaModule->quota;
$quotaModule->response=[200,'{"status":1}',array_slice($quotaHeaders,1)];
check(str_contains($quotaModule->CheckPushover(true,$quotaModule->token,$poInputs['PushoverUser']),'angenommen') && $known===$quotaModule->quota,'Fehlende Header verändern weder Versand noch letzten Stand');
$quotaHeaders[1]='X-Limit-App-Remaining: 0';
$quotaModule->response=[429,'{"status":0}',$quotaHeaders];
check(str_contains($quotaModule->CheckPushover(true,$quotaModule->token,$poInputs['PushoverUser']),'429') &&
    str_contains($quotaModule->fields['PushoverQuotaInfo'],'100,00 %'),'Erschöpftes Kontingent bei HTTP 429 anzeigen');
$quotaModule->token=$draftToken;
check(str_contains($quotaItems()[6]['caption'],'Noch keine Daten'),'Kein fremdes Kontingent nach Tokenwechsel');
$quotaModule->token=$poInputs['PushoverToken'];
$quotaModule->quota=json_encode(['reset'=>time()-1]+json_decode($quotaModule->quota,true));
check(str_contains($quotaItems()[6]['caption'],'Neuer Abrechnungszeitraum'),'Abgelaufene Kontingente nicht weiter anzeigen');

$compact=new ReflectionMethod(InfoCenter::class,'pushTitle');
$exact='Info – '.str_repeat('a',21).'ü';
check(strlen($exact)===32 && $compact->invoke($push,'Info',substr($exact,strlen('Info – ')))===$exact,
    'Genau 32 UTF-8-Bytes bleiben erhalten');
foreach (['Alarm','Info','Warnung','Entwarnung','TEST'] as $level) {
    foreach (['Wörter'=>'Fenster · Temperaturüberwachung im Büro','Umlaute'=>str_repeat('ü',32),
              'Emoji'=>str_repeat('👩‍🔧',6),'Akzente'=>str_repeat("a\u{0308}",24)] as $case=>$label) {
        $short=$compact->invoke($push,$level,$label);
        check(strlen($short)<=32 && preg_match('//u',$short) && str_starts_with($short,$level.' – ')
            && str_ends_with($short,'…') && !str_ends_with($short,"\u{200D}…") && !str_ends_with($short,'a…'),
            'UTF-8-Grenze für '.$level.' · '.$case);
    }
}

$detailModule=new InfoCenter();
$detailModule->targets=[['VisuID'=>2],['VisuID'=>3]];
foreach ([81001,81002,81003] as $detailID) {
    $samples[$detailID]=['VariableType'=>$detailID===81001?1:0,'VariableUpdated'=>time()];
    $values[$detailID]=$detailID===81001?12:false;
}
$detailBase=['Enabled'=>true,'AutoPush'=>true,'Source'=>81001,'GroupName'=>'Warnmeldungen','Priority'=>'Warnung','Op'=>'>'];
$detailModule->rules=[
    ['Limit'=>'15','DeviceLabel'=>'Stufe A','Body'=>'Erster Hinweis']+$detailBase,
    ['Limit'=>'20','DeviceLabel'=>'Stufe B','Body'=>'Zweiter Hinweis','GateRows'=>[['GateID'=>81003,'GateOp'=>'Ein']]]+$detailBase,
    ['Source'=>81002,'DeviceLabel'=>'Kontakt','Op'=>'Ein']+$detailBase,
    ['Enabled'=>false,'Limit'=>'8']+$detailBase
];
$out=[];
$detailModule->ApplyChanges();
$g=$detailModule->tile['groups'][0];
check($g['total']===3 && $g['ok'] && !$g['items'],'Drei aktivierte Melder zählen trotz gesperrter Zusatzbedingung als überwacht');
check(array_column($g['details'],'device')===['Stufe A','Stufe B','Kontakt'] && $g['details'][1]['blocked']
    && array_column($g['details'],'value')===['12','12','Aus'],'Werte und Zusatzbedingungen je Melder statt je Ziel oder Variablen-ID');
$values[81001]=17;
$detailModule->Tick();
check(count($out)===2 && $out[0][2]==='Erster Hinweis','Erste Meldung an beide Ziel-Visus');
$values[81003]=true;
$values[81001]=22;
$detailModule->Tick();
$g=$detailModule->tile['groups'][0];
check(count($out)===4 && $out[2][2]==='Zweiter Hinweis' && $g['total']===3 && count($g['items'])===1
    && count(array_column($g['details'],'priority'))===2,'Zwei unabhängige Nachrichten für dieselbe Variable und eine kompakte Zeile');
$detailModule->rules[2]['Source']=9999;
$detailModule->ApplyChanges();
$g=$detailModule->tile['groups'][0];
check($g['details'][2]['issue'] && $g['total']===3,'Fehlende Variable ist in den Details erkennbar');

// A dedicated percentage source needs neither a second variable nor a power threshold.
$pct = new InfoCenter();
$out = [];
$fixture[81010] = ['ObjectName'=>'Keller\Drucker\Fortschritt'];
$samples[81010] = ['VariableType'=>2,'VariableUpdated'=>1];
$values[81010] = 100;
$progressRule = ['Source'=>81010,'DeviceLabel'=>'Drucker','Enabled'=>true,'GroupName'=>'Fertigmelder',
    'Op'=>'100 %','AutoPush'=>true,'Body'=>'{gerät} bei {fortschritt}'];
$pct->rules = [$progressRule];
$pct->ApplyChanges();
$pct->Tick();
check($pct->status===102 && !$out && $pct->tile['groups'][0]['machines'][0]['phase']==='idle','Vorhandene 100 % beim Einrichten bleiben still');
$editor = array_column(editorFields(json_decode($pct->RuleEditor(json_encode($progressRule)),true)),null,'name');
check(in_array('100 %',array_column($editor['Op']['options'],'value'),true) && !$editor['FinishMinutes']['visible']
    && !$editor['Limit']['visible'],'Prozentmodus ohne zweite Variable, Grenzwert oder Wartezeit');
$pct->UpdatePreview(json_encode(['_field'=>'GroupName','GroupName'=>'Fertigmelder','Source'=>81010]));
check(in_array('100 %',array_column($pct->fields['OpOptions'],'value'),true),'Prozentmodus direkt beim Gruppenwechsel verfügbar');
$updatePercent = static function($value) use ($pct,&$values) {
    $values[81010] = $value;
    $pct->MessageSink(time(),81010,VM_UPDATE,[$value,true]);
};
$updatePercent(0);
check(!$out && $pct->tile['groups'][0]['machines'][0]['phase']==='idle','Null Prozent bedeutet Stillstand');
$updatePercent(42.5);
$cycle = $pct->tile['groups'][0]['machines'][0];
check($cycle['phase']==='running' && $cycle['progress']===42.5 && $cycle['start']!=='–','Echter Fortschritt mit Startzeit');
$editor = array_column(editorFields(json_decode($pct->RuleEditor(json_encode($progressRule)),true)),null,'name');
check(str_contains($editor['PreviewPush']['caption'],'Drucker bei 42,5 %'),'Fortschritt als formatierter Platzhalter');
$channels = ['ToLaMetric'=>true,'ToVoiceMonkey'=>true,'ToSMS'=>true,'ToMail'=>true,'ToPushover'=>true];
foreach (['DisplayText','SpeechText','SMSText','MailText','PushoverText'] as $field) {
    $channels[$field] = '{fortschritt}';
}
$preview = array_column(editorFields(json_decode($pct->RuleEditor(json_encode($channels + $progressRule)),true)),null,'name');
foreach (['Display','Speech','SMS','Mail','Pushover'] as $channel) {
    check(str_contains($preview['Preview'.$channel]['caption'],'42,5 %'),'Fortschritt in der Vorschau für '.$channel);
}
$updatePercent(101);
check(!$out && $pct->tile['groups'][0]['invalid']===1,'Ungültiger Fortschritt löst keine Meldung aus');
$updatePercent(99.9);
check(!$out,'Kein Aufrunden auf 100 %');
$updatePercent(100);
$pct->Tick();
$pct->ApplyChanges();
$pct->Tick();
check(count($out)===1 && $out[0][2]==='Drucker bei 100 %' && $pct->tile['groups'][0]['items'][0]['phase']==='finished','Genau eine Meldung bei 100 % auch nach Übernehmen');
$completed = $pct->tile['groups'][0]['items'][0];
$updatePercent(0);
$pct->Tick();
$pct->ApplyChanges();
$resetGroup = $pct->tile['groups'][0];
check(count($out)===1 && $resetGroup['items'][0]['end']===$completed['end']
    && $resetGroup['items'][0]['duration']===$completed['duration']
    && str_contains($resetGroup['details'][0]['value'],'0 %'),'Rücksetzen nach 100 % behält Endzeit und zeigt den Livewert ohne erneuten Versand');
$updatePercent(5);
check(!$pct->tile['groups'][0]['items'] && $pct->tile['groups'][0]['machines'][0]['phase']==='running','Neuer Start ersetzt die Fertigmeldung nach Rücksetzen');
$updatePercent(0);
$updatePercent(100);
check(count($out)===1,'Abgebrochener Lauf löst später keine Fertigmeldung aus');
$updatePercent(1);
$updatePercent(100.0);
check(count($out)===2,'Neuer Lauf meldet erneut bei 100 %');
$updatePercent(0);
$previous = json_decode($pct->history,true);
foreach ($previous as &$entry) {
    $entry['started']=strtotime('today')-900;
    $entry['ended']=$entry['belowSince']=strtotime('today')-1;
}
unset($entry);
$pct->history=json_encode($previous);
$pct->Tick();
check(count($out)===2 && !$pct->tile['groups'][0]['items'] && $pct->tile['groups'][0]['machines'][0]['phase']==='idle',
    'Fertigmeldung nach Rücksetzen verschwindet nach Mitternacht');
$samples[700]=$samples[705]=['VariableType'=>2,'VariableUpdated'=>1];
$values[700]=0;
$values[705]=70;
$pct->rules=[$progressRule,
    ['Enabled'=>true,'GroupName'=>'Fertigmelder','Source'=>700,'Op'=>'<','Limit'=>'5','AutoPush'=>false],
    ['Enabled'=>true,'GroupName'=>'Fertigmelder','Source'=>705,'Op'=>'<','Limit'=>'5','AutoPush'=>false],
    ['Enabled'=>true,'GroupName'=>'Fertigmelder','Source'=>1,'Op'=>'Aus','AutoPush'=>false],
    ['Enabled'=>false]+$progressRule];
$pct->ApplyChanges();
$four=$pct->tile['groups'][0];
check($four['total']===4 && count($four['details'])===4 && str_contains($four['details'][1]['value'],'Nicht in Betrieb')
    && str_contains($four['details'][2]['value'],'läuft') && $four['details'][2]['source']===IPS_GetLocation(705),
    'Alle vier aktivierten Fertigmelder mit Livewert, Pfad und Status in der Detailliste');
$values[700]=90;
$pct->rules=[['Enabled'=>true,'Source'=>700,'GroupName'=>'Fertigmelder','Op'=>'<','Limit'=>'5','AutoPush'=>false]];
$pct->ApplyChanges();
check(!isset($pct->tile['groups'][0]['machines'][0]['progress']),'Kein geschätzter Fortschritt bei Leistung');
