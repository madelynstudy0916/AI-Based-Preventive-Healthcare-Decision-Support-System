"""Read-only parity against original CDC calculated fields; never reconstruct/fit.

Produces a small anonymous regression-fixture extract and an aggregate receipt.
The original XPT and every existing processed/research artifact stay unchanged.
"""
from pathlib import Path
from decimal import Decimal
import json
import math

import numpy as np
import pandas as pd

from cdc_lifestyle_encoder import activity_component,capacity,dietary_component,ENCODER_VERSION,ENCODER_SIGNATURE

ROOT=Path(__file__).resolve().parents[1]
BASE=ROOT/'ml_experiments/cdc_lifestyle_comparison'
FOODS=['FRUITJU1','FRUIT1','FVBEANS','FVGREEN','FVORANG','VEGETAB1']
DAILY=['FTJUDA1_','FRUTDA1_','BEANDAY_','GRENDAY_','ORNGDAY_','VEGEDA1_']
FIELDS=['EXERANY2','PAMISS1_','FC60_','MAXVO2_','SEX','_AGE80','PA1MIN_','_FRUTSUM','_VEGESUM',
        'EXRACT11','EXRACT21','EXEROFT1','EXEROFT2','EXERHMM1','EXERHMM2',
        'METVL11_','METVL21_','ACTIN11_','ACTIN21_','PAFREQ1_','PAFREQ2_','PADUR1_','PADUR2_',
        '_MINAC11','_MINAC21','PAMIN11_','PAMIN21_',*FOODS,*DAILY]


def value(item):
    return None if pd.isna(item) else (0 if item==2.0**-260 else float(item))


def run():
    failures={}; examples=[]; fixtures=[]; counts={'rows':0,'complete_active':0,'explicit_inactive':0,'age_formula':0,'diet_components':0,'diet_totals':0}
    def check(name,actual,expected):
        same=(actual is None and expected is None) or (actual is not None and expected is not None and abs(actual-expected)<1e-6)
        if not same:
            failures[name]=failures.get(name,0)+1
            if len(examples)<12: examples.append({'field':name,'actual':actual,'cdc':expected})
    with pd.read_sas(BASE/'data/raw/LLCP2015.XPT',format='xport',chunksize=25000) as reader:
        for chunk in reader:
            for values in chunk[FIELDS].itertuples(index=False,name=None):
                row=dict(zip(FIELDS,map(value,values))); counts['rows']+=1
                if row['EXERANY2']==2: counts['explicit_inactive']+=1
                if row['EXERANY2']==1 and row['PAMISS1_']==0 and row['FC60_'] is not None and row['FC60_']<99900:
                    counts['complete_active']+=1
                    fc=Decimal(str(row['FC60_']))/100
                    calculated=[]
                    for i in [1,2]:
                        code=row['EXRACT11' if i==1 else 'EXRACT21']
                        if code is None: raise ValueError('CDC complete record unexpectedly has missing activity type.')
                        comp=activity_component(int(code),None if row[f'EXEROFT{i}'] is None else int(row[f'EXEROFT{i}']),
                                                None if row[f'EXERHMM{i}'] is None else int(row[f'EXERHMM{i}']),fc,i==2)
                        calculated.append(comp)
                        for field,actual in [(f'METVL{i}1_',comp['met']*10),(f'ACTIN{i}1_',comp['intensity']),
                                             (f'PAFREQ{i}_',None if comp['frequency'] is None else comp['frequency']*1000),
                                             (f'PADUR{i}_',comp['duration']),(f'_MINAC{i}1',comp['weekly_minutes']),(f'PAMIN{i}1_',comp['equivalent_minutes'])]:
                            check(field,actual,row[field])
                    check('PA1MIN_',sum(c['equivalent_minutes'] for c in calculated),row['PA1MIN_'])
                    if row['_AGE80'] is not None and 18<=row['_AGE80']<80 and row['SEX'] in [1,2]:
                        vo2,computed_fc=capacity(int(row['_AGE80']),int(row['SEX']))
                        check('MAXVO2_',float(vo2*100),row['MAXVO2_']); check('FC60_',float(computed_fc*100),row['FC60_'])
                        counts['age_formula']+=1
                    if len(fixtures)<20:
                        fixtures.append({'source_activity':{k:row[k] for k in FIELDS[:29]},'expected_components':calculated})
                decoded=[]
                for raw,expected in zip(FOODS,DAILY):
                    result=None if row[raw] is None else dietary_component(int(row[raw]))
                    decoded.append(result)
                    if result is not None:
                        counts['diet_components']+=1
                        check(expected,float(result*100),row[expected])
                if all(v is not None for v in decoded):
                    check('_FRUTSUM',float(sum(decoded[:2])*100),row['_FRUTSUM'])
                    check('_VEGESUM',float(sum(decoded[2:])*100),row['_VEGESUM'])
                    counts['diet_totals']+=1
    audit={'encoder_version':ENCODER_VERSION,'encoder_signature':ENCODER_SIGNATURE,'counts':counts,'mismatches':failures,'examples':examples,
           'scope':'Official activity intermediates and final totals; exact-age formula parity only where public non-capped age is available. No inferred exact ages above 80.',
           'reconstruction_performed':False,'model_fits':0}
    destination=BASE/'data/integration-preservation-v1/encoder-parity-audit.json'
    with destination.open('x',encoding='utf-8') as stream: json.dump(audit,stream,indent=2,allow_nan=False)
    if failures: raise ValueError(json.dumps(audit))
    destination=ROOT/'ML/tests/fixtures/cdc_lifestyle_golden.json'; destination.parent.mkdir(parents=True,exist_ok=True)
    with destination.open('x',encoding='utf-8') as stream:
        json.dump({'provenance':'Anonymous test fixtures from the existing original BRFSS 2015 XPT; no target labels or respondent identifiers.',
                   'encoder_version':ENCODER_VERSION,'cases':fixtures},stream,indent=2,allow_nan=False)
    print(json.dumps(audit),flush=True)


if __name__=='__main__': run()
