from pathlib import Path
import hashlib,re,json
out=Path('probe_output')
out.mkdir(exist_ok=True)
bootstrap="""<?php
function observeDecision($id,$v) {
    $GLOBALS['count'][$id][(int)(bool)$v]++;
    return $v;
}
register_shutdown_function(function(){
    file_put_contents(__DIR__.'/counts.json',json_encode($GLOBALS['count'],JSON_PRETTY_PRINT));
});
"""
meta={}
for name,method in [('CinemaAdminService','validateSchedule'),('BookingService','calculateSummary'),('AuthService','verifyEmailChangeOtp')]:
 f=Path('app/Services',name+'.php')
 src=f.read_text(encoding='utf8')
 lines=src.splitlines()
 begin=next(i for i,s in enumerate(lines) if 'function '+method+'(' in s)
 end=next(i for i in range(begin+1,len(lines)) if lines[i]=='    }')
 meta[method]={'sha256':hashlib.sha256(f.read_bytes()).hexdigest(),'decisions':{}}
 def tag(i,label=''):
    global bootstrap
    k=method+'@'+str(i+1)+label
    meta[method]['decisions'][k]=src.splitlines()[i].strip()
    bootstrap+="$GLOBALS['count']['"+k+"']=[0,0];\n"
    return k
 for i in range(begin,end):
    s=lines[i]
    m=re.match(r'(.*?\b(?:if|elseif) \()(.*)(\) \{)$',s)
    if m:
        a,b,c=m.groups()
        if b.startswith('! $normalizedDate ||'):
            x,y=b.split(' || ')
            b=f"observeDecision('{tag(i,'a')}',{x}) || observeDecision('{tag(i,'b')}',{y})"
        else:b=f"observeDecision('{tag(i)}',{b})"
        lines[i]=a+b+c
    elif 'foreach (' in s:
        k=tag(i)
        j=next(j for j in range(i+1,end) if lines[j]==s[:s.index('foreach')]+'}')
        lines[i]+=f" observeDecision('{k}',true);"
        lines[j]+=f" observeDecision('{k}',false);"
    elif 'catch (' in s:
        k=tag(i)
        lines[i]=f"            observeDecision('{k}',false); "+s+f" observeDecision('{k}',true);"
 (out/f.name).write_text('\n'.join(lines)+'\n',encoding='utf8')
 bootstrap+="require __DIR__.'/"+f.name+"';\n"
(out/'bootstrap.php').write_text(bootstrap,encoding='utf8')
(out/'mapping.json').write_text(json.dumps(meta,indent=2,ensure_ascii=False),encoding='utf8')