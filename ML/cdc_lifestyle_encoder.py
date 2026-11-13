"""Canonical BRFSS 2015 CV4 raw-answer encoder. No models, I/O writes or fitting."""
from __future__ import annotations

import hashlib
import json
import math
from decimal import Decimal, ROUND_HALF_UP
from pathlib import Path

SCHEMA_VERSION = "cdc_lifestyle_v1"
ENCODER_VERSION = "brfss2015-cv4-encoder-v1"
RULES_PATH = Path(__file__).with_name("cdc_activity_codes.json")
RULES = json.loads(RULES_PATH.read_text(encoding="utf-8"))
ACTIVITIES = {int(code): (label, Decimal(str(met))) for code, (label, met) in RULES["activities"].items()}
ENCODER_SIGNATURE = hashlib.sha256(Path(__file__).read_bytes() + RULES_PATH.read_bytes()).hexdigest()
FEATURES = ["HighBP", "HighChol", "BMI", "Smoker", "ActivityMinutes", "FruitFrequency", "VegetableFrequency", "GenHlth", "Sex", "Age"]
FOOD_FIELDS = ["FRUITJU1", "FRUIT1", "FVBEANS", "FVGREEN", "FVORANG", "VEGETAB1"]
ANSWER_FIELDS = {"diagnosed", "Sex", "age_years", "height_cm", "weight_kg", "HighBP", "HighChol", "Smoker", "GenHlth", "activity_any", "activities", "diet"}


class EncodingError(ValueError):
    def __init__(self, field: str, message: str):
        self.errors = {field: [message]}
        super().__init__(message)


def number(value, field: str, low: float, high: float, integer=False) -> float | int:
    if isinstance(value, bool) or not isinstance(value, (int, float, str)) or value == "":
        raise EncodingError(field, "Enter a known numeric answer; unknown is not zero.")
    try:
        parsed = float(value)
    except (TypeError, ValueError, OverflowError):
        raise EncodingError(field, "Enter a valid number.") from None
    if not math.isfinite(parsed) or not low <= parsed <= high or (integer and not parsed.is_integer()):
        raise EncodingError(field, f"Enter {'a whole number' if integer else 'a number'} from {low:g} to {high:g}.")
    return int(parsed) if integer else parsed


def sas_round(value: Decimal | float, places=0) -> Decimal:
    return Decimal(str(value)).quantize(Decimal(1).scaleb(-places), rounding=ROUND_HALF_UP)


def capacity(age: int, raw_sex: int) -> tuple[Decimal, Decimal]:
    if not 18 <= age <= 99 or raw_sex not in (1, 2):
        raise ValueError("Exact age 18–99 and original SEX=1/2 are required.")
    vo2 = sas_round(Decimal(60)-Decimal(".55")*age if raw_sex == 1 else Decimal(48)-Decimal(".37")*age, 2)
    return vo2, sas_round(Decimal(".60")*vo2/Decimal("3.5"), 2)


def activity_component(code: int, raw_frequency: int | None, raw_duration: int | None, fc: Decimal, second=False) -> dict:
    """CV4 chain, including documented zero/exclusion overrides and each rounding step."""
    if second and code == 88:
        return {"met": 0.0, "intensity": 0, "frequency": None, "duration": None, "weekly_minutes": 0, "equivalent_minutes": 0}
    if code not in ACTIVITIES:
        raise ValueError("Unsupported activity code; unknown is not Other.")
    met = ACTIVITIES[code][1]
    intensity = 2 if met >= fc else (1 if met >= 3 else 0)
    duration = None if raw_duration in (None, 777, 999) else (raw_duration // 100)*60 + raw_duration % 100
    frequency = None
    if raw_frequency is not None and 101 <= raw_frequency <= 199:
        frequency = Decimal(raw_frequency - 100)
    elif raw_frequency is not None and 201 <= raw_frequency <= 299:
        frequency = sas_round(Decimal(raw_frequency - 200)*7/30, 3)
    weekly = None if duration is None or frequency is None else int(sas_round(frequency*duration)) if duration >= 10 else 0
    if duration is not None and 0 <= duration < 10:
        weekly = 0
    if intensity == 0 or code in (34, 60, 67, 69):
        weekly = 0
    equivalent = 0 if intensity == 0 else (None if weekly is None else int(sas_round(weekly * (2 if intensity == 2 else 1))))
    return {"met": float(met), "intensity": intensity, "frequency": None if frequency is None else float(frequency),
            "duration": duration, "weekly_minutes": weekly, "equivalent_minutes": equivalent}


def dietary_component(raw_code: int) -> Decimal | None:
    if raw_code == 555:
        return Decimal(0)
    if raw_code == 300:
        return Decimal(".02")
    for lower, upper, offset, divisor in [(101,199,100,1),(201,299,200,7),(301,399,300,30)]:
        if lower <= raw_code <= upper:
            return sas_round(Decimal(raw_code-offset)/divisor, 2)
    return None


def encode(payload: object) -> dict:
    if not isinstance(payload, dict) or set(payload) - {"schema_version", "answers", "expected_encoding_hash"} or payload.get("schema_version") != SCHEMA_VERSION:
        raise EncodingError("assessment", "Use the supported detailed assessment schema.")
    answers = payload.get("answers")
    if not isinstance(answers, dict) or set(answers) != ANSWER_FIELDS:
        raise EncodingError("assessment", "Complete the supported questionnaire without extra or missing fields.")
    if answers["diagnosed"] not in ("no", "unknown"):
        raise EncodingError("diagnosed", "Use existing-care guidance for a known diabetes or prediabetes diagnosis.")
    normalized = {"diagnosed": answers["diagnosed"]}
    for field, lo, hi, integer in [("Sex",0,1,True),("age_years",18,99,True),("height_cm",100,250,False),
                                   ("weight_kg",20,400,False),("HighBP",0,1,True),("HighChol",0,1,True),("Smoker",0,1,True),("GenHlth",1,5,True)]:
        normalized[field] = number(answers[field], field, lo, hi, integer)
    bmi = normalized["weight_kg"] / (normalized["height_cm"]/100)**2
    if not 12 <= bmi <= 98:
        raise EncodingError("weight_kg", "Calculated BMI must be within this prototype's supported 12–98 kg/m². Check your height and weight.")
    age = normalized["age_years"]
    age_code = 1 if age <= 24 else min(13, 2+(age-25)//5)
    vo2, fc = capacity(age, 1 if normalized["Sex"] == 1 else 2)
    any_activity = answers["activity_any"]
    if any_activity not in ("yes", "no"):
        raise EncodingError("activity_any", "Choose a known activity answer. Not sure cannot be scored.")
    normalized.update({"activity_any": any_activity, "activities": [], "diet": {}})
    components = []
    if any_activity == "yes":
        records = answers["activities"]
        if not isinstance(records, (list, dict)) or len(records) != 2:
            raise EncodingError("activities.0.code", "Complete both activity records, choosing No other activity when applicable.")
        for i in range(2):
            record = records[i] if isinstance(records, list) else records.get(str(i), records.get(i))
            prefix = f"activities.{i}"
            if not isinstance(record, dict) or set(record)-{"code","frequency","period","hours","minutes"}:
                raise EncodingError(prefix+".code", "Choose a supported activity record.")
            code = number(record.get("code"), prefix+".code", 1, 98, True)
            if i == 1 and code == 88:
                normalized["activities"].append({"code": 88})
                components.append(activity_component(88,None,None,fc,True))
                continue
            if code not in ACTIVITIES:
                raise EncodingError(prefix+".code", "Choose a known activity from the list; unknown is not Other.")
            frequency = number(record.get("frequency"), prefix+".frequency", 1, 99, True)
            period = record.get("period")
            if period not in ("week", "month"):
                raise EncodingError(prefix+".period", "Choose times per week or month.")
            hours = number(record.get("hours"),prefix+".hours",0,9,True)
            minutes = number(record.get("minutes"),prefix+".minutes",0,59,True)
            raw_frequency = (100 if period == "week" else 200)+frequency
            normalized["activities"].append({"code":code,"frequency":frequency,"period":period,"hours":hours,"minutes":minutes})
            components.append(activity_component(code,raw_frequency,hours*100+minutes,fc,i==1))
    else:
        # The explicit no response is the source's documented structural zero.
        normalized["activities"] = []
    total_minutes = sum(item["equivalent_minutes"] for item in components)
    if total_minutes > 99999:
        raise EncodingError("activities.0.frequency", "The calculated activity total is outside the model schema. Check periods and durations.")
    diet = answers["diet"]
    if not isinstance(diet, dict) or set(diet) != set(FOOD_FIELDS):
        raise EncodingError("diet", "Complete all six dietary categories.")
    food_totals = []
    for field in FOOD_FIELDS:
        record = diet[field]
        if not isinstance(record,dict) or set(record)-{"mode","count","period"}:
            raise EncodingError(f"diet.{field}.mode", "Choose a supported dietary response.")
        mode = record.get("mode")
        if mode in ("never", "less_monthly"):
            raw = 555 if mode == "never" else 300
            normalized["diet"][field] = {"mode": mode}
        elif mode == "frequency":
            count = number(record.get("count"), f"diet.{field}.count", 1, 99, True)
            period = record.get("period")
            if period not in ("day","week","month"):
                raise EncodingError(f"diet.{field}.period", "Choose a daily, weekly or monthly frequency.")
            raw = {"day":100,"week":200,"month":300}[period]+count
            normalized["diet"][field] = {"mode":mode,"count":count,"period":period}
        else:
            raise EncodingError(f"diet.{field}.mode", "Choose a known frequency. Unknown cannot be replaced by never.")
        food_totals.append(dietary_component(raw))
    fruit, vegetables = sum(food_totals[:2]), sum(food_totals[2:])
    if fruit > 16 or vegetables > 23:
        raise EncodingError("diet", "The combined dietary frequencies exceed the survey's accepted range. Check counts and periods; values cannot be clipped.")
    features = {"HighBP":normalized["HighBP"],"HighChol":normalized["HighChol"],"BMI":int(round(bmi)),"Smoker":normalized["Smoker"],
                "ActivityMinutes":total_minutes,"FruitFrequency":float(fruit),"VegetableFrequency":float(vegetables),
                "GenHlth":normalized["GenHlth"],"Sex":normalized["Sex"],"Age":age_code}
    identity = {"schema_version":SCHEMA_VERSION,"encoder_version":ENCODER_VERSION,"encoder_signature":ENCODER_SIGNATURE,"answers":normalized,"features":features}
    encoding_hash = hashlib.sha256(json.dumps(identity,sort_keys=True,separators=(",",":"),allow_nan=False).encode()).hexdigest()
    return {**identity, "encoding_hash":encoding_hash,"bmi":bmi,
            "derivation": {"maxvo2":float(vo2),"functional_capacity":float(fc),"activity_components":components,"diet_components_per_day":[float(v) for v in food_totals]},
            "warnings": ["Activity total is unusually large; review durations and periods."] if total_minutes > 20160 else []}
