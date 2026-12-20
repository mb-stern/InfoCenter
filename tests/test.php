<?php
// Offline-Test. Die Symcon- und Versandfunktionen sind vollständig simuliert.
const VM_UPDATE = 1, KL_ERROR = 2;
class IPSModuleStrict {
    public int $InstanceID = 10;
    public array $rules = [], $watch = [];
    public array $fields = [];
    public string $ignored='{}';
    function UpdateFormField($k,$attr,$json) {$this->fields[$k]=json_decode($json,true);}
    public string $history = '{}';
    public int $status;
    public function ApplyChanges(): void {}
    public array $targets = [['VisuID'=>2]];
    function ReadPropertyString($k) {return json_encode($k==='Targets' ? $this->targets : $this->rules);}
    function ReadPropertyInteger($k) {return 2;}
    function ReadAttributeString($k) {return $k==='Ignored' ? $this->ignored : $this->history;}
    function WriteAttributeString($k,$v) {if ($k==='Ignored') $this->ignored=$v; else $this->history=$v;}
    function GetMessageList() {return $this->watch;}
    function GetReferenceList() {return [];}
    function RegisterReference($id) {}
    function RegisterMessage($id,$msg) {$this->watch[$id]=[$msg];}
    function UnregisterMessage($id,$msg) {unset($this->watch[$id]);}
    function SetTimerInterval($k,$i) {}
    function SetStatus($s) {$this->status=$s;}
    function LogMessage($text,$level) {throw new Exception($text);}
}
function IPS_SemaphoreEnter(...$args) {return true;}
function IPS_SemaphoreLeave(...$args) {}
function IPS_VariableExists($id) {return isset($GLOBALS['samples'][$id]) || in_array($id,[1,4,5]);}
function IPS_InstanceExists($id) {return in_array($id,[2,3]);}
function IPS_GetVariable($id) {return $GLOBALS['samples'][$id] ?? ['VariableType'=>$id===4 ? 2 : 0];}
function IPS_GetInstance($id) {return ['ModuleInfo'=>['ModuleID'=>$id]];}
function IPS_GetModule($id) {return ['Prefix'=>$id===2?'VISU':'WFC'];}
function IPS_GetName($id) {return 'Tür';}
function GetValue($id) {return $GLOBALS['values'][$id];}
function VISU_PostNotificationEx(...$args) {$GLOBALS['out'][]=$args;return 123;}
function WFC_PushNotification(...$args) {$GLOBALS['out'][]=$args;return true;}
function check($ok,$name) {
    if (!$ok) throw new Exception($name);
    echo "OK $name\n";
}
$manifest=json_decode(file_get_contents(__DIR__.'/../PushZentrale/module.json'),true,512,JSON_THROW_ON_ERROR);
check(!array_diff(['id','name','type','vendor','aliases','url','parentRequirements','childRequirements','implemented','prefix'],array_keys($manifest))
    && filter_var($manifest['url'], FILTER_VALIDATE_URL),'Modulbeschreibung und URL');
require __DIR__.'/../PushZentrale/module.php';
$values=[1=>false,4=>-14.5,5=>false];
$out=[];
$m=new PushZentrale();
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
check($out===[[2,'Alarm – Symcon','Tür meldet Ein','','siren',0]],'Kachel, Ton, Alarm, keine Duplikate');
$values[1]=false;
$m->Tick();
check(count($out)===2 && $out[1][2]==='Zu','Entwarnung');
$m->targets=[['VisuID'=>3]];
$m->rules=[['Enabled'=>true,'Source'=>4,'Op'=>'>','Limit'=>'-15,0','Priority'=>'Warnung','Target'=>2,'Presence'=>5]];
$m->ApplyChanges();
$m->Tick();
check(count($out)===2 && !isset($m->watch[1]),'Anwesenheitsfilter und Abmeldung');
$values[5]=true;
$m->Tick();
check($out[2]===[3,'Warnung – Symcon','Tür meldet -14.5','bell',0],'WebFront und Grenzwert');
$m->targets=[['VisuID'=>2]];
$m->rules=[['Source'=>1,'Enabled'=>true,'Delay'=>1,'Repeat'=>2,'Cooldown'=>3]];
$m->ApplyChanges();
$values[1]=true;
$m->Tick();
check(count($out)===3,'Verzögerung');
function ageState($field,$age) {
    global $m;
    $h=json_decode($m->history,true);
    $h[array_key_first($h)][$field]=time()-$age;
    $m->history=json_encode($h);
    $m->Tick();
}
ageState('since',65);
check(count($out)===4 && $out[3][1]==='Info – Symcon','Info nach Wartezeit');
ageState('last',130);
check(count($out)===4,'Sperrzeit');
ageState('last',185);
check(count($out)===5,'Wiederholung');
$m->rules=[['From'=>'26:00']+$row];
$m->ApplyChanges();
check($m->status===201 && str_contains($m->CheckRules(),'HH:MM'),'Fehlerprüfung');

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
$m->rules=[$row,array_replace($row,['Title'=>'Zweite Regel'])];
$m->ApplyChanges();
$m->Tick();
check(array_column($out,0)===[2,3,2,3],'Alle Regeln nutzen dieselben globalen Ziele');

function IPS_GetVariableList() {return array_keys($GLOBALS['samples']);}
function IPS_GetLocation($id) {return "Raum / $id";}
function IPS_GetObject($id) {return ['ObjectName'=>$id===106?'Akku':'Gerät','ObjectIdent'=>$id===107?'LOWBAT':''];}
function IPS_VariableProfileExists($key) {return false;}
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
$m=new PushZentrale();
$m->Suggest('[]',0);
$list=array_column($m->fields['Suggestions'],null,'ID');
check(count($list)===9 && !isset($list[105]) && $list[104]['Kind']==='Schalter','Schaltaktion und deaktivierte Aktion');
check($list[101]['Hint']==='Schalterdarstellung' && $list[103]['Condition']==='= 4','Neue Darstellung und Enumeration');
check($list[102]['Condition']==='< 20' && $list[106]['Condition']==='Wert festlegen','Prozent und unklare Akkustufen');
check($list[107]['Kind']==='Batterie' && $list[108]['Kind']==='Batterie' && $list[109]['Condition']==='Aus','Ident, Altprofil und invertierter Zustand');
$m->Suggest('[]',-101);
check(!in_array(101,array_column($m->fields['Suggestions'],'ID')),'Ignorieren');
$m->Suggest('[]',-1);
check(count($m->fields['Suggestions'])===9,'Ignorierliste leeren');
$m->Suggest('[{"Source":103,"Body":"Entwurf"}]',102);
$draft=$m->fields['Rules'];
check(count($draft)===2 && $draft[0]['Body']==='Entwurf' && !$draft[1]['Enabled'] && $draft[1]['Limit']==='20','Deaktivierter Entwurf und Erhalt offener Änderungen');
$m->Suggest(json_encode($draft),102);
check(count($m->fields['Rules'])===2 && count($m->fields['Suggestions'])===7,'Keine doppelten Vorschläge');

$form=json_decode(file_get_contents(__DIR__.'/../PushZentrale/form.json'),true,512,JSON_THROW_ON_ERROR);
$names=array_column($form['elements'],'name');
$panel=$form['elements'][3]['items'];
check(in_array('Rules',$names,true) && $panel[2]['name']==='Suggestions','Regeln und Vorschläge im selben Formularbereich');
$buttons=[$panel[1],...$panel[3]['items']];
foreach ($buttons as $button) {
    $code=$button['onClick'];
    token_get_all('<?php '.$code,TOKEN_PARSE);
    check(str_starts_with($code,'if (!isset($Rules)') && str_contains($code,'return;') &&
        str_contains($code,'foreach ($Rules as $row)'),'Geschützter Zugriff – '.$button['caption']);
}
