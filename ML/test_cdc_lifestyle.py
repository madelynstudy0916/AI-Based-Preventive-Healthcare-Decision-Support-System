"""Software-only fixtures and real saved-artifact contract tests; never fit models."""
import copy
import json
import unittest
from decimal import Decimal
from pathlib import Path
from unittest.mock import patch

from flask import Flask

from cdc_lifestyle_encoder import encode, capacity, activity_component, dietary_component, EncodingError, SCHEMA_VERSION
from cdc_lifestyle import CdcLifestyleModel, create_blueprint, MODEL_VERSION, THRESHOLD, FEATURES


def valid_answers():
    return {"diagnosed":"no","Sex":0,"age_years":35,"height_cm":170,"weight_kg":72.25,
            "HighBP":1,"HighChol":0,"Smoker":0,"GenHlth":3,"activity_any":"yes",
            "activities":[{"code":64,"frequency":3,"period":"week","hours":0,"minutes":30},{"code":88}],
            "diet":{"FRUITJU1":{"mode":"never"},"FRUIT1":{"mode":"frequency","count":1,"period":"day"},
                    "FVBEANS":{"mode":"frequency","count":1,"period":"week"},"FVGREEN":{"mode":"frequency","count":3,"period":"week"},
                    "FVORANG":{"mode":"frequency","count":2,"period":"month"},"VEGETAB1":{"mode":"frequency","count":1,"period":"day"}}}


class EncoderTest(unittest.TestCase):
    def test_anonymous_original_survey_fixtures_match_recorded_cdc_intermediates(self):
        fixtures=json.loads((Path(__file__).parent/'tests/fixtures/cdc_lifestyle_golden.json').read_text())
        self.assertEqual(len(fixtures['cases']),20)
        for case in fixtures['cases']:
            row=case['source_activity']; fc=Decimal(str(row['FC60_']))/100
            for i in [1,2]:
                component=activity_component(int(row['EXRACT11' if i==1 else 'EXRACT21']),
                    None if row[f'EXEROFT{i}'] is None else int(row[f'EXEROFT{i}']),
                    None if row[f'EXERHMM{i}'] is None else int(row[f'EXERHMM{i}']),fc,i==2)
                self.assertEqual(component,case['expected_components'][i-1])

    def test_known_features_and_source_frequency_units(self):
        result=encode({"schema_version":SCHEMA_VERSION,"answers":valid_answers()})
        self.assertEqual(list(result["features"]),FEATURES)
        self.assertEqual(result["features"],dict(HighBP=1,HighChol=0,BMI=25,Smoker=0,ActivityMinutes=90,FruitFrequency=1.0,VegetableFrequency=1.64,GenHlth=3,Sex=0,Age=4))

    def test_age_and_raw_sex_change_source_intensity_not_user_rated_intensity(self):
        self.assertEqual(capacity(35,2),(Decimal('35.05'),Decimal('6.01')))
        self.assertEqual(capacity(36,2),(Decimal('34.68'),Decimal('5.95')))
        self.assertEqual(activity_component(37,101,45,capacity(35,2)[1])["equivalent_minutes"],45)
        self.assertEqual(activity_component(37,101,45,capacity(36,2)[1])["equivalent_minutes"],90)
        self.assertEqual(activity_component(47,102,30,capacity(99,2)[1])["equivalent_minutes"],120)

    def test_monthly_rounding_precedes_duration_and_vigorous_doubling(self):
        result=activity_component(64,201,15,Decimal('6.01'))
        self.assertEqual(result["frequency"],.233)
        self.assertEqual(result["weekly_minutes"],3)
        self.assertEqual(activity_component(37,201,15,Decimal('5.95'))["equivalent_minutes"],6)

    def test_short_excluded_second_none_and_structural_inactivity_are_distinct(self):
        self.assertEqual(activity_component(37,105,9,Decimal('5.95'))["equivalent_minutes"],0)
        self.assertEqual(activity_component(69,105,130,Decimal('5.95'))["equivalent_minutes"],0)
        self.assertEqual(activity_component(88,None,None,Decimal('5.95'),True)["equivalent_minutes"],0)
        answers=valid_answers(); answers["activity_any"]="no"; answers["activities"]=[]
        self.assertEqual(encode({"schema_version":SCHEMA_VERSION,"answers":answers})["features"]["ActivityMinutes"],0)

    def test_less_monthly_is_not_never_or_unknown(self):
        self.assertEqual(dietary_component(300),Decimal('.02'))
        self.assertEqual(dietary_component(555),Decimal(0))
        self.assertIsNone(dietary_component(777))
        self.assertEqual(dietary_component(201),Decimal('.14'))
        self.assertEqual(dietary_component(301),Decimal('.03'))

    def test_unknown_missing_extra_nonfinite_and_unsupported_values_cannot_be_imputed(self):
        for field,value in [("Sex","unknown"),("HighChol","unknown"),("age_years",100),("weight_kg",float('nan')),("Sex",True),("activity_any","unknown")]:
            with self.subTest(field=field):
                answers=valid_answers(); answers[field]=value
                with self.assertRaises(EncodingError): encode({"schema_version":SCHEMA_VERSION,"answers":answers})
        answers=valid_answers(); answers["diet"]["FRUIT1"]={"mode":"unknown"}
        with self.assertRaises(EncodingError): encode({"schema_version":SCHEMA_VERSION,"answers":answers})
        answers=valid_answers(); answers["features"]={}
        with self.assertRaises(EncodingError): encode({"schema_version":SCHEMA_VERSION,"answers":answers})

    def test_normalized_review_hash_is_stable_and_tracks_raw_answers(self):
        answers=valid_answers()
        one=encode({"schema_version":SCHEMA_VERSION,"answers":answers})
        two=encode({"schema_version":SCHEMA_VERSION,"answers":one["answers"]})
        self.assertEqual(one["encoding_hash"],two["encoding_hash"])
        answers["diagnosed"]="unknown"
        changed=encode({"schema_version":SCHEMA_VERSION,"answers":answers})
        self.assertNotEqual(one["encoding_hash"],changed["encoding_hash"])
        self.assertEqual(one["features"],changed["features"])


class LifestyleEndpointTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        with patch('sklearn.pipeline.Pipeline.fit',side_effect=AssertionError('HTTP never fits')):
            cls.model=CdcLifestyleModel()
        if cls.model.pipeline is None: raise AssertionError('Approved local artifact must pass integrity checks.')

    def app(self,model=None):
        app=Flask(__name__); app.register_blueprint(create_blueprint(model or self.model))
        return app.test_client()

    def test_real_artifact_encode_review_and_prediction_contract(self):
        client=self.app(); payload={"schema_version":SCHEMA_VERSION,"answers":valid_answers()}
        with patch('sklearn.pipeline.Pipeline.fit',side_effect=AssertionError('No fit')):
            encoded=client.post('/encode/cdc/lifestyle',json=payload)
            self.assertEqual(encoded.status_code,200)
            payload['expected_encoding_hash']=encoded.json['encoding_hash']
            response=client.post('/predict/cdc/lifestyle',json=payload)
        self.assertEqual(response.status_code,200)
        self.assertEqual(response.json['model_version'],MODEL_VERSION)
        self.assertEqual(response.json['threshold'],THRESHOLD)
        self.assertEqual(response.json['features'],FEATURES)
        self.assertEqual(response.json['predicted_outcome'],int(response.json['score']>=THRESHOLD))
        self.assertEqual(response.json['explanation']['method'],'not_available')
        self.assertNotIn('contributions',response.json['explanation'])

    def test_missing_invalid_or_stale_review_is_not_predicted(self):
        client=self.app()
        for payload in [None,[],{},dict(schema_version=SCHEMA_VERSION,answers={})]:
            self.assertEqual(client.post('/predict/cdc/lifestyle',json=payload).status_code,422)
        payload={"schema_version":SCHEMA_VERSION,"answers":valid_answers(),"expected_encoding_hash":"stale"}
        self.assertEqual(client.post('/predict/cdc/lifestyle',json=payload).status_code,409)

    def test_missing_artifact_fails_closed_but_encode_does_not_need_a_model(self):
        import tempfile
        with tempfile.TemporaryDirectory() as directory:
            client=self.app(CdcLifestyleModel(directory))
            payload={"schema_version":SCHEMA_VERSION,"answers":valid_answers()}
            encoded=client.post('/encode/cdc/lifestyle',json=payload)
            self.assertEqual(encoded.status_code,200)
            payload['expected_encoding_hash']=encoded.json['encoding_hash']
            response=client.post('/predict/cdc/lifestyle',json=payload)
            self.assertEqual(response.status_code,503)
            self.assertNotIn(directory,str(response.json))

    def test_existing_real_lr_endpoint_remains_compatible_without_fitting(self):
        import app as service
        values=dict(HighBP=1,HighChol=0,BMI=25,Smoker=0,PhysActivity=1,Fruits=1,Veggies=1,GenHlth=2,Sex=0,Age=4)
        with patch('sklearn.pipeline.Pipeline.fit',side_effect=AssertionError('No fit')):
            response=service.app.test_client().post('/predict/cdc',json=values)
        self.assertEqual(response.status_code,200)
        self.assertEqual(response.json['model_version'],'cdc-lr-10-v2.0.0')
        self.assertEqual(response.json['threshold'],.5435921636671758)
        self.assertEqual(response.json['explanation']['method'],'standardised_linear_log_odds')


if __name__ == '__main__': unittest.main()
