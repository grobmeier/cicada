from pathlib import Path
from statistics import median
import csv, json, math

if not __debug__:
    raise SystemExit("Run Python without -O to validate every measurement.")

names={'plain':'Plain PHP','cicada':'Cicada (no cache)','flight':'Flight','slim':'Slim','cached':'Slim + cache','automatic':'Cicada (automatic cache)','production':'Cicada (prebuilt cache)'}
jobs={'hello':'Greeting','json':'JSON webhook','mixed':'100 mixed','shared':'100 shared','distinct':'100 distinct','missing':'100 miss','large':'1,000 shared'}
runs=[json.loads(Path(f'runs/{i}.json').read_text()) for i in range(1,4)]
assert [d['run'] for d in runs]==[1,2,3]

def pct(values,q):
    return sorted(values)[math.ceil(q*len(values))-1]

def write(file,rows):
    with open(file,'w',newline='') as f:
        writer=csv.DictWriter(f, fieldnames=rows[0])
        writer.writeheader()
        writer.writerows(rows)

rows=[]
total=0
for job in jobs:
    for app in names:
        rates=[]; lat=[]; service=[]; peaks=[]; alloc=[]; byrun=[]
        for d in runs:
            batchrates=[]
            assert len(d['measurements'])==343
            for i in range(1,8):
                label=f'{app}-{job}-{i}'
                n,rate,p50,p95,times=d['measurements'][label]
                duration=d['server'][label]
                reserved=d['reserved'][label]
                assert len(times)==len(reserved)==len(duration)==n==300
                assert min(reserved)>0 and min(times)>0 and min(duration)>0 and rate>0
                assert p95==pct(times,0.95)/1000 and p50==pct(times,0.5)/1000
                rates.append(rate); batchrates.append(rate)
                lat.extend(times); service.extend(duration); alloc.extend(reserved)
                total+=n
            byrun.append(median(batchrates))
            assert len(d['peaks'][app][job])==12 and min(d['peaks'][app][job])>0
            peaks.extend(d['peaks'][app][job])
        row=dict(workload=jobs[job],app=names[app],requests=len(lat),rps=round(median(rates),1),
                 p50_us=round(pct(lat,.50)/1000,1),p95_us=round(pct(lat,.95)/1000,1),
                 fpm_us=median(service),peak_KiB=round(median(peaks)/1024,1),
                 reserved_MiB=median(alloc)/1048576,
                 run1=round(byrun[0]),run2=round(byrun[1]),run3=round(byrun[2]))
        rows.append(row)
        print(*row.values())
assert total==308700
print('Total',total)
workers=[]
for stage in ['small','resident']:
    for app in names:
        vals=[]
        for d in runs:
            assert len(d[stage][app])==4
            assert set(d['small'][app])==set(d['resident'][app])
            vals.extend(d[stage][app].values())
        private=[v['Private_Clean']+v['Private_Dirty'] for v in vals]
        row=dict(stage=stage,app=names[app],private_KiB=median(private),low=min(private),high=max(private),
                 pss_KiB=median(v['Pss'] for v in vals),rss_KiB=median(v['Rss'] for v in vals))
        workers.append(row)
        print(*row.values())
write('results.csv',rows)
write('workers.csv',workers)
