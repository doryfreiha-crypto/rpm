-- ================================================================
--  RPM — Demo Patient Seed  (12 patients, all conditions covered)
--  Password for all patients: Patient@123
-- ================================================================
USE rpm_db;

SET @doctor_id = 2;
SET @added_by  = 2;
SET @pw = '$2y$12$BVnH4M2pTMYgouSJrmm6x.H3alEZ5I8qwxJqXuV7jlvwHfgfUUSFi';

-- All vitals use this consistent column list:
-- (patient_id, heart_rate, systolic_bp, diastolic_bp, respiratory_rate,
--  spo2, o2_device, o2_flow_rate, temperature, blood_glucose, weight_kg,
--  notes, source, recorded_at)

-- ================================================================
--  Patient 1 — Margaret Thompson  (CHF + Hypertension, 68F)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','Margaret Thompson','m.thompson@demo.rpm',@pw,'555-201-0001');
SET @p1 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p1,'1956-03-14','female','O+',162.5,74.2,'chf,hypertension','Daniel Thompson','555-201-0002',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,
   hr_min,hr_max,hr_min_t2,hr_max_t2,hr_min_t3,hr_max_t3,
   systolic_min,systolic_max,systolic_min_t2,systolic_max_t2,systolic_min_t3,systolic_max_t3,
   diastolic_min,diastolic_max,diastolic_min_t2,diastolic_max_t2,diastolic_min_t3,diastolic_max_t3,
   spo2_min,spo2_min_t2,spo2_min_t3,
   rr_min,rr_max,rr_min_t2,rr_max_t2,rr_min_t3,rr_max_t3,
   temp_min,temp_max,temp_min_t2,temp_max_t2,temp_min_t3,temp_max_t3)
VALUES (@p1,
   50,100,45,110,40,120,
   90,155,85,165,80,175,
   60,95,55,105,50,110,
   92.0,90.0,88.0,
   10,24,8,28,6,32,
   35.5,38.5,35.0,39.0,34.5,39.5);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p1,'I50.9','2019-06-10','Chronic systolic heart failure, managed on beta-blocker + ACEi',@added_by),
  (@p1,'I10','2015-02-20','Stage 2 hypertension',@added_by),
  (@p1,'E78.5','2017-09-12','Mixed hyperlipidaemia — on statin',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p1,1,'moderate','Rash and urticaria',@added_by),
  (@p1,21,'severe','Bronchospasm',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,smoking_packs_per_day,smoking_years,alcohol_status,exercise_level,diet_type,marital_status,living_situation,occupation)
VALUES (@p1,'former',1.0,20,'occasional','light','low_sodium','widowed','alone','Retired schoolteacher');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p1, 82,152, 92,18, 94.5,'room_air',  NULL,37.1,NULL,74.6,NULL,'manual',DATE_SUB(NOW(),INTERVAL 88 DAY)),
(@p1, 88,158, 96,20, 93.2,'room_air',  NULL,37.0,NULL,75.1,'Mild ankle swelling reported','manual',DATE_SUB(NOW(),INTERVAL 81 DAY)),
(@p1, 76,148, 90,18, 95.0,'room_air',  NULL,36.8,NULL,74.3,NULL,'manual',DATE_SUB(NOW(),INTERVAL 74 DAY)),
(@p1, 94,163, 99,23, 91.5,'nasal_cannula',2.0,37.3,NULL,75.8,'Increased dyspnoea — diuretic adjusted','manual',DATE_SUB(NOW(),INTERVAL 67 DAY)),
(@p1, 79,150, 91,19, 94.0,'room_air',  NULL,36.9,NULL,75.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 60 DAY)),
(@p1, 85,154, 93,20, 93.5,'room_air',  NULL,37.2,NULL,75.3,NULL,'manual',DATE_SUB(NOW(),INTERVAL 53 DAY)),
(@p1, 72,144, 88,17, 95.5,'room_air',  NULL,36.7,NULL,74.0,'Feeling better today','manual',DATE_SUB(NOW(),INTERVAL 46 DAY)),
(@p1, 99,169,102,25, 90.2,'nasal_cannula',2.0,37.6,NULL,76.4,'Acute exacerbation — ED visit','manual',DATE_SUB(NOW(),INTERVAL 39 DAY)),
(@p1, 86,155, 94,21, 92.8,'nasal_cannula',2.0,37.1,NULL,75.5,'Post-ED follow-up','manual',DATE_SUB(NOW(),INTERVAL 32 DAY)),
(@p1, 80,149, 90,18, 94.2,'room_air',  NULL,36.8,NULL,74.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 25 DAY)),
(@p1, 75,143, 87,17, 95.8,'room_air',  NULL,36.6,NULL,74.1,NULL,'manual',DATE_SUB(NOW(),INTERVAL 18 DAY)),
(@p1, 83,151, 92,19, 94.0,'room_air',  NULL,37.0,NULL,74.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 11 DAY)),
(@p1, 89,157, 95,20, 93.0,'room_air',  NULL,37.2,NULL,74.9,NULL,'manual',DATE_SUB(NOW(),INTERVAL  4 DAY)),
(@p1, 77,146, 89,18, 94.8,'room_air',  NULL,36.9,NULL,74.3,'Stable — tolerating meds well','manual',DATE_SUB(NOW(),INTERVAL  1 DAY));

-- ================================================================
--  Patient 2 — Robert Nguyen  (COPD + Hypertension, 73M)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','Robert Nguyen','r.nguyen@demo.rpm',@pw,'555-201-0003');
SET @p2 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p2,'1952-07-22','male','A+',175.0,82.5,'copd,hypertension','Lisa Nguyen','555-201-0004',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,
   hr_min,hr_max,hr_min_t2,hr_max_t2,hr_min_t3,hr_max_t3,
   systolic_min,systolic_max,systolic_min_t2,systolic_max_t2,systolic_min_t3,systolic_max_t3,
   diastolic_min,diastolic_max,
   spo2_min,spo2_min_t2,spo2_min_t3,
   rr_min,rr_max,rr_min_t2,rr_max_t2,rr_min_t3,rr_max_t3,
   temp_min,temp_max)
VALUES (@p2,
   50,100,45,110,40,120,
   90,155,85,165,80,175,
   60,100,
   90.0,88.0,85.0,
   12,26,10,30,8,34,
   35.5,38.5);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p2,'J44.9','2016-11-05','COPD — GOLD Stage III, on LABA/LAMA + ICS',@added_by),
  (@p2,'I10','2012-04-18','Hypertension — controlled on amlodipine',@added_by),
  (@p2,'F17.210','2021-03-01','Nicotine dependence — 40 pack-year history',@added_by),
  (@p2,'D64.9','2020-07-14','Anaemia of chronic disease',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p2,2,'mild','Diarrhoea',@added_by),
  (@p2,22,'moderate','GI bleeding',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,smoking_packs_per_day,smoking_years,alcohol_status,exercise_level,diet_type,marital_status,living_situation,occupation)
VALUES (@p2,'former',2.0,35,'never','sedentary','low_sodium','married','with_partner','Retired factory worker');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p2, 88,148,90,24,91.2,'nasal_cannula',2.0,36.8,NULL,82.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 90 DAY)),
(@p2, 92,152,93,26,89.5,'nasal_cannula',2.0,37.4,NULL,82.5,'Increased cough and sputum','manual',DATE_SUB(NOW(),INTERVAL 83 DAY)),
(@p2, 95,156,96,28,87.8,'nasal_cannula',3.0,38.0,NULL,83.0,'Exacerbation — started antibiotics','manual',DATE_SUB(NOW(),INTERVAL 76 DAY)),
(@p2, 86,150,91,24,90.8,'nasal_cannula',2.0,37.2,NULL,82.8,'Improving','manual',DATE_SUB(NOW(),INTERVAL 69 DAY)),
(@p2, 82,146,88,22,92.0,'nasal_cannula',2.0,36.9,NULL,82.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 62 DAY)),
(@p2, 90,153,92,25,90.5,'nasal_cannula',2.0,37.1,NULL,82.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 55 DAY)),
(@p2, 84,148,89,23,91.5,'nasal_cannula',2.0,36.7,NULL,82.2,NULL,'manual',DATE_SUB(NOW(),INTERVAL 48 DAY)),
(@p2, 96,158,97,27,88.2,'nasal_cannula',3.0,37.8,NULL,83.2,'Second exacerbation this quarter','manual',DATE_SUB(NOW(),INTERVAL 41 DAY)),
(@p2, 88,151,91,25,90.2,'nasal_cannula',2.0,37.3,NULL,82.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 34 DAY)),
(@p2, 83,147,88,23,91.8,'nasal_cannula',2.0,36.8,NULL,82.1,NULL,'manual',DATE_SUB(NOW(),INTERVAL 27 DAY)),
(@p2, 79,144,87,22,92.5,'nasal_cannula',2.0,36.6,NULL,82.0,'Stable on current regimen','manual',DATE_SUB(NOW(),INTERVAL 20 DAY)),
(@p2, 85,149,90,24,91.0,'nasal_cannula',2.0,37.0,NULL,82.3,NULL,'manual',DATE_SUB(NOW(),INTERVAL 13 DAY)),
(@p2, 87,151,91,24,90.8,'nasal_cannula',2.0,36.9,NULL,82.4,NULL,'manual',DATE_SUB(NOW(),INTERVAL  6 DAY)),
(@p2, 81,145,88,23,91.5,'nasal_cannula',2.0,36.8,NULL,82.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL  1 DAY));

-- ================================================================
--  Patient 3 — Patricia Davis  (Type 2 Diabetes + Hypertension, 59F)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','Patricia Davis','p.davis@demo.rpm',@pw,'555-201-0005');
SET @p3 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p3,'1965-11-08','female','B+',165.0,91.3,'diabetes_t2,hypertension','Kevin Davis','555-201-0006',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,
   hr_min,hr_max,
   systolic_min,systolic_max,systolic_min_t2,systolic_max_t2,systolic_min_t3,systolic_max_t3,
   diastolic_min,diastolic_max,
   spo2_min,rr_min,rr_max,temp_min,temp_max,
   glucose_min,glucose_max,glucose_min_t2,glucose_max_t2,glucose_min_t3,glucose_max_t3)
VALUES (@p3,
   50,110,
   90,160,85,170,80,180,
   60,100,
   93.0,10,22,35.5,38.5,
   70.0,200.0,60.0,250.0,50.0,300.0);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p3,'E11.65','2014-05-20','T2DM with recurrent hyperglycaemia — on metformin + SGLT2i',@added_by),
  (@p3,'I10','2013-09-14','Hypertension — on ARB',@added_by),
  (@p3,'E78.5','2016-01-10','Hyperlipidaemia — on rosuvastatin',@added_by),
  (@p3,'E66.01','2018-03-22','Morbid obesity — BMI 34',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p3,5,'moderate','Rash and fever',@added_by),
  (@p3,24,'severe','GI ulceration',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,alcohol_status,exercise_level,exercise_days_week,exercise_types,diet_type,marital_status,living_situation,occupation)
VALUES (@p3,'never','occasional','light',2,'Walking','diabetic','married','with_family','Office administrator');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p3, 78,158,96,16,97.0,'room_air',NULL,36.8,182.0,91.5,'Fasting glucose elevated','manual',DATE_SUB(NOW(),INTERVAL 88 DAY)),
(@p3, 80,162,98,17,96.5,'room_air',NULL,37.0,215.0,92.0,'Post-meal — poor adherence reported','manual',DATE_SUB(NOW(),INTERVAL 81 DAY)),
(@p3, 74,154,93,16,97.5,'room_air',NULL,36.7,168.0,91.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 74 DAY)),
(@p3, 82,165,100,17,96.8,'room_air',NULL,37.1,248.0,92.5,'HbA1c review ordered','manual',DATE_SUB(NOW(),INTERVAL 67 DAY)),
(@p3, 76,156,95,16,97.2,'room_air',NULL,36.9,175.0,91.3,NULL,'manual',DATE_SUB(NOW(),INTERVAL 60 DAY)),
(@p3, 79,160,97,17,97.0,'room_air',NULL,37.0,190.0,91.8,'Dietitian referral made','manual',DATE_SUB(NOW(),INTERVAL 53 DAY)),
(@p3, 73,151,92,15,97.8,'room_air',NULL,36.6,155.0,90.5,'Improved adherence','manual',DATE_SUB(NOW(),INTERVAL 46 DAY)),
(@p3, 77,155,94,16,97.3,'room_air',NULL,36.8,162.0,90.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 39 DAY)),
(@p3, 81,161,99,17,96.9,'room_air',NULL,37.1,230.0,91.5,'Glucose spike — skipped medication','manual',DATE_SUB(NOW(),INTERVAL 32 DAY)),
(@p3, 75,153,93,16,97.5,'room_air',NULL,36.7,158.0,91.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 25 DAY)),
(@p3, 72,149,90,15,97.9,'room_air',NULL,36.5,142.0,90.2,'Best reading this month','manual',DATE_SUB(NOW(),INTERVAL 18 DAY)),
(@p3, 78,155,94,16,97.2,'room_air',NULL,36.9,168.0,90.7,NULL,'manual',DATE_SUB(NOW(),INTERVAL 11 DAY)),
(@p3, 76,153,92,16,97.4,'room_air',NULL,36.8,155.0,90.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL  4 DAY)),
(@p3, 74,150,91,15,97.6,'room_air',NULL,36.7,148.0,90.3,'Stable — continue current plan','manual',DATE_SUB(NOW(),INTERVAL  1 DAY));

-- ================================================================
--  Patient 4 — James Wilson  (CHF + Type 2 Diabetes, 65M)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','James Wilson','j.wilson@demo.rpm',@pw,'555-201-0007');
SET @p4 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p4,'1960-09-30','male','O-',178.0,88.0,'chf,diabetes_t2','Carol Wilson','555-201-0008',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,
   hr_min,hr_max,hr_min_t2,hr_max_t2,hr_min_t3,hr_max_t3,
   systolic_min,systolic_max,systolic_min_t2,systolic_max_t2,systolic_min_t3,systolic_max_t3,
   diastolic_min,diastolic_max,
   spo2_min,spo2_min_t2,spo2_min_t3,
   rr_min,rr_max,rr_min_t2,rr_max_t2,rr_min_t3,rr_max_t3,
   temp_min,temp_max,
   glucose_min,glucose_max,glucose_min_t2,glucose_max_t2,glucose_min_t3,glucose_max_t3)
VALUES (@p4,
   50,100,45,110,40,120,
   90,155,85,165,80,175,
   60,95,
   92.0,90.0,88.0,
   10,24,8,28,6,32,
   35.5,38.5,
   70.0,200.0,60.0,250.0,50.0,300.0);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p4,'I50.1','2020-08-15','Left ventricular failure — EF 35%, on bisoprolol + sacubitril/valsartan',@added_by),
  (@p4,'E11.21','2011-06-01','T2DM with early nephropathy — eGFR 52',@added_by),
  (@p4,'N18.3','2021-02-10','CKD Stage 3a secondary to diabetic nephropathy',@added_by),
  (@p4,'E78.2','2015-05-05','Mixed hyperlipidaemia',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p4,19,'severe','Red man syndrome',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,alcohol_status,exercise_level,diet_type,marital_status,living_situation,occupation)
VALUES (@p4,'former','never','sedentary','diabetic','married','with_partner','Self-employed accountant');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p4, 76,138,84,17,93.8,'room_air',NULL,36.9,172.0,88.2,NULL,'manual',DATE_SUB(NOW(),INTERVAL 89 DAY)),
(@p4, 84,144,88,19,92.5,'room_air',NULL,37.1,195.0,89.0,'Fluid retention — weight up 1 kg','manual',DATE_SUB(NOW(),INTERVAL 82 DAY)),
(@p4, 80,140,86,18,93.2,'room_air',NULL,36.8,180.0,88.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 75 DAY)),
(@p4, 91,150,92,22,91.0,'nasal_cannula',2.0,37.4,210.0,90.5,'Exacerbation — admitted for IV diuretics','manual',DATE_SUB(NOW(),INTERVAL 68 DAY)),
(@p4, 82,141,87,19,92.8,'room_air',NULL,37.0,185.0,88.8,'Post-discharge','manual',DATE_SUB(NOW(),INTERVAL 61 DAY)),
(@p4, 77,136,83,18,93.5,'room_air',NULL,36.7,165.0,88.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 54 DAY)),
(@p4, 73,133,81,17,94.0,'room_air',NULL,36.5,155.0,87.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 47 DAY)),
(@p4, 88,147,90,20,92.0,'room_air',NULL,37.2,200.0,89.5,'Glucose elevated — dietary review','manual',DATE_SUB(NOW(),INTERVAL 40 DAY)),
(@p4, 79,139,85,18,93.2,'room_air',NULL,36.8,175.0,88.3,NULL,'manual',DATE_SUB(NOW(),INTERVAL 33 DAY)),
(@p4, 75,135,82,17,93.8,'room_air',NULL,36.6,160.0,87.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 26 DAY)),
(@p4, 78,137,84,18,93.5,'room_air',NULL,36.9,168.0,88.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 19 DAY)),
(@p4, 82,141,87,19,92.8,'room_air',NULL,37.0,178.0,88.4,NULL,'manual',DATE_SUB(NOW(),INTERVAL 12 DAY)),
(@p4, 76,136,83,17,93.8,'room_air',NULL,36.7,162.0,87.9,NULL,'manual',DATE_SUB(NOW(),INTERVAL  5 DAY)),
(@p4, 74,134,82,17,94.0,'room_air',NULL,36.6,155.0,87.6,'Stable','manual',DATE_SUB(NOW(),INTERVAL  1 DAY));

-- ================================================================
--  Patient 5 — Susan Martinez  (CHF + Hypertension + Diabetes T2, 76F)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','Susan Martinez','s.martinez@demo.rpm',@pw,'555-201-0009');
SET @p5 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p5,'1949-04-02','female','AB+',158.0,70.5,'chf,hypertension,diabetes_t2','Carlos Martinez','555-201-0010',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,
   hr_min,hr_max,hr_min_t2,hr_max_t2,hr_min_t3,hr_max_t3,
   systolic_min,systolic_max,systolic_min_t2,systolic_max_t2,systolic_min_t3,systolic_max_t3,
   diastolic_min,diastolic_max,
   spo2_min,spo2_min_t2,spo2_min_t3,
   rr_min,rr_max,rr_min_t2,rr_max_t2,rr_min_t3,rr_max_t3,
   temp_min,temp_max,
   glucose_min,glucose_max,glucose_min_t2,glucose_max_t2,glucose_min_t3,glucose_max_t3)
VALUES (@p5,
   50,100,45,110,40,120,
   90,150,85,160,80,170,
   60,95,
   92.0,90.0,88.0,
   10,24,8,28,6,32,
   35.5,38.5,
   70.0,200.0,60.0,250.0,50.0,300.0);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p5,'I50.9','2017-12-01','CHF — EF 40%, on furosemide + carvedilol',@added_by),
  (@p5,'I10','2010-03-15','Long-standing hypertension — multi-drug regimen',@added_by),
  (@p5,'E11.40','2009-07-28','T2DM with peripheral neuropathy',@added_by),
  (@p5,'I25.10','2018-05-19','CAD — previous NSTEMI, stent in LAD',@added_by),
  (@p5,'E03.9','2015-11-06','Hypothyroidism — on levothyroxine',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p5,1,'severe','Anaphylaxis — carries EpiPen',@added_by),
  (@p5,5,'severe','Cross-reactive with penicillin',@added_by),
  (@p5,28,'mild','Hepatotoxicity',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,alcohol_status,exercise_level,diet_type,marital_status,living_situation,occupation)
VALUES (@p5,'never','never','sedentary','diabetic','widowed','with_family','Retired');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p5, 74,145,88,18,93.5,'room_air',  NULL,37.0,185.0,70.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 91 DAY)),
(@p5, 80,152,93,20,92.0,'room_air',  NULL,37.2,210.0,71.5,'Multiple abnormalities — care plan reviewed','manual',DATE_SUB(NOW(),INTERVAL 84 DAY)),
(@p5, 70,141,85,17,94.0,'room_air',  NULL,36.8,172.0,70.3,NULL,'manual',DATE_SUB(NOW(),INTERVAL 77 DAY)),
(@p5, 86,158,96,22,91.0,'nasal_cannula',2.0,37.5,228.0,72.0,'Hospitalisation — acute decompensation','manual',DATE_SUB(NOW(),INTERVAL 70 DAY)),
(@p5, 76,147,89,19,92.8,'nasal_cannula',2.0,37.1,195.0,71.0,'Post-hospital discharge','manual',DATE_SUB(NOW(),INTERVAL 63 DAY)),
(@p5, 72,143,87,18,93.2,'room_air',  NULL,36.9,180.0,70.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 56 DAY)),
(@p5, 68,138,84,17,93.8,'room_air',  NULL,36.7,165.0,70.0,'Gradual improvement','manual',DATE_SUB(NOW(),INTERVAL 49 DAY)),
(@p5, 75,144,88,18,93.5,'room_air',  NULL,37.0,178.0,70.4,NULL,'manual',DATE_SUB(NOW(),INTERVAL 42 DAY)),
(@p5, 79,149,91,19,92.5,'room_air',  NULL,37.2,198.0,71.2,'Glucose trending up again','manual',DATE_SUB(NOW(),INTERVAL 35 DAY)),
(@p5, 73,142,86,18,93.8,'room_air',  NULL,36.8,170.0,70.2,NULL,'manual',DATE_SUB(NOW(),INTERVAL 28 DAY)),
(@p5, 70,139,84,17,94.0,'room_air',  NULL,36.6,158.0,70.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 21 DAY)),
(@p5, 74,143,87,18,93.5,'room_air',  NULL,36.9,165.0,70.3,NULL,'manual',DATE_SUB(NOW(),INTERVAL 14 DAY)),
(@p5, 77,146,89,19,93.0,'room_air',  NULL,37.0,172.0,70.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL  7 DAY)),
(@p5, 72,141,86,17,93.8,'room_air',  NULL,36.8,162.0,70.1,'Stable on current regimen','manual',DATE_SUB(NOW(),INTERVAL  1 DAY));

-- ================================================================
--  Patient 6 — Thomas Anderson  (Hypertension, 56M)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','Thomas Anderson','t.anderson@demo.rpm',@pw,'555-201-0011');
SET @p6 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p6,'1969-06-17','male','A-',181.0,95.0,'hypertension','Angela Anderson','555-201-0012',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,
   hr_min,hr_max,
   systolic_min,systolic_max,systolic_min_t2,systolic_max_t2,systolic_min_t3,systolic_max_t3,
   diastolic_min,diastolic_max,diastolic_min_t2,diastolic_max_t2,diastolic_min_t3,diastolic_max_t3,
   spo2_min,rr_min,rr_max,temp_min,temp_max)
VALUES (@p6,
   50,110,
   90,165,85,175,80,185,
   60,105,55,110,50,115,
   95.0,10,22,35.5,38.5);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p6,'I10','2018-08-22','Stage 2 hypertension — on ACEi + thiazide',@added_by),
  (@p6,'E78.00','2019-02-14','Hypercholesterolaemia — on statin',@added_by),
  (@p6,'E66.9','2020-11-30','Obesity — BMI 29, enrolled in weight management',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p6,22,'mild','Dyspepsia',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,alcohol_status,alcohol_drinks_week,exercise_level,exercise_days_week,exercise_types,diet_type,marital_status,living_situation,occupation)
VALUES (@p6,'never','moderate',8,'moderate',3,'Cycling, Swimming','low_sodium','married','with_partner','IT project manager');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p6, 72,162, 98,16,97.5,'room_air',NULL,36.8,NULL,95.2,'Work stress noted','manual',DATE_SUB(NOW(),INTERVAL 85 DAY)),
(@p6, 75,168,102,16,97.2,'room_air',NULL,36.9,NULL,95.5,'Dose titration needed','manual',DATE_SUB(NOW(),INTERVAL 78 DAY)),
(@p6, 70,158, 95,15,97.8,'room_air',NULL,36.7,NULL,94.8,'Medication changed to amlodipine','manual',DATE_SUB(NOW(),INTERVAL 71 DAY)),
(@p6, 68,154, 93,15,98.0,'room_air',NULL,36.6,NULL,94.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 64 DAY)),
(@p6, 74,160, 97,16,97.5,'room_air',NULL,36.8,NULL,95.0,'Weekend reading','manual',DATE_SUB(NOW(),INTERVAL 57 DAY)),
(@p6, 71,156, 94,15,97.8,'room_air',NULL,36.7,NULL,94.6,NULL,'manual',DATE_SUB(NOW(),INTERVAL 50 DAY)),
(@p6, 69,152, 92,15,98.1,'room_air',NULL,36.5,NULL,94.2,'Good response to new medication','manual',DATE_SUB(NOW(),INTERVAL 43 DAY)),
(@p6, 72,155, 94,16,97.7,'room_air',NULL,36.8,NULL,94.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 36 DAY)),
(@p6, 76,163, 99,17,97.3,'room_air',NULL,37.0,NULL,95.1,'Stressful week at work','manual',DATE_SUB(NOW(),INTERVAL 29 DAY)),
(@p6, 70,153, 93,15,97.9,'room_air',NULL,36.6,NULL,94.4,NULL,'manual',DATE_SUB(NOW(),INTERVAL 22 DAY)),
(@p6, 68,150, 91,15,98.2,'room_air',NULL,36.5,NULL,94.0,'Best BP reading this year','manual',DATE_SUB(NOW(),INTERVAL 15 DAY)),
(@p6, 71,153, 93,15,98.0,'room_air',NULL,36.7,NULL,94.3,NULL,'manual',DATE_SUB(NOW(),INTERVAL  8 DAY)),
(@p6, 73,156, 95,16,97.6,'room_air',NULL,36.9,NULL,94.7,NULL,'manual',DATE_SUB(NOW(),INTERVAL  3 DAY)),
(@p6, 70,151, 92,15,98.1,'room_air',NULL,36.6,NULL,94.1,'Stable — continue current plan','manual',DATE_SUB(NOW(),INTERVAL  1 DAY));

-- ================================================================
--  Patient 7 — Linda Johnson  (COPD, 70F)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','Linda Johnson','l.johnson@demo.rpm',@pw,'555-201-0013');
SET @p7 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p7,'1955-01-25','female','B+',163.0,68.0,'copd','Michael Johnson','555-201-0014',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,
   hr_min,hr_max,hr_min_t2,hr_max_t2,hr_min_t3,hr_max_t3,
   systolic_min,systolic_max,diastolic_min,diastolic_max,
   spo2_min,spo2_min_t2,spo2_min_t3,
   rr_min,rr_max,rr_min_t2,rr_max_t2,rr_min_t3,rr_max_t3,
   temp_min,temp_max,temp_min_t2,temp_max_t2,temp_min_t3,temp_max_t3)
VALUES (@p7,
   50,100,45,110,40,120,
   90,155,60,95,
   90.0,88.0,85.0,
   12,28,10,32,8,36,
   35.5,38.5,35.0,39.5,34.5,40.0);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p7,'J44.1','2013-09-10','COPD — GOLD Stage II, on SABA + ICS inhaler',@added_by),
  (@p7,'J45.50','2008-12-05','Severe persistent asthma — overlapping syndrome',@added_by),
  (@p7,'D50.9','2022-01-18','Iron-deficiency anaemia — on ferrous sulfate',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p7,1,'moderate','Urticaria',@added_by),
  (@p7,12,'mild','GI upset',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,smoking_packs_per_day,smoking_years,alcohol_status,exercise_level,diet_type,marital_status,living_situation,occupation)
VALUES (@p7,'former',1.5,30,'never','light','no_restriction','divorced','alone','Part-time librarian');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p7, 84,140,86,22,92.5,'nasal_cannula',2.0,36.9,NULL,68.2,NULL,'manual',DATE_SUB(NOW(),INTERVAL 87 DAY)),
(@p7, 90,146,89,25,90.8,'nasal_cannula',2.0,37.3,NULL,68.5,'Productive cough','manual',DATE_SUB(NOW(),INTERVAL 80 DAY)),
(@p7, 86,142,87,23,91.5,'nasal_cannula',2.0,37.0,NULL,68.2,NULL,'manual',DATE_SUB(NOW(),INTERVAL 73 DAY)),
(@p7, 93,149,91,27,89.0,'nasal_cannula',3.0,38.2,NULL,68.8,'Exacerbation — rescue inhaler use++','manual',DATE_SUB(NOW(),INTERVAL 66 DAY)),
(@p7, 87,144,88,24,91.2,'nasal_cannula',2.0,37.1,NULL,68.1,'On course of prednisolone','manual',DATE_SUB(NOW(),INTERVAL 59 DAY)),
(@p7, 82,140,85,22,92.0,'nasal_cannula',2.0,36.8,NULL,67.9,NULL,'manual',DATE_SUB(NOW(),INTERVAL 52 DAY)),
(@p7, 79,138,84,21,92.5,'nasal_cannula',2.0,36.7,NULL,68.0,'Stable period','manual',DATE_SUB(NOW(),INTERVAL 45 DAY)),
(@p7, 85,142,87,23,91.8,'nasal_cannula',2.0,37.0,NULL,68.2,NULL,'manual',DATE_SUB(NOW(),INTERVAL 38 DAY)),
(@p7, 88,145,89,24,91.0,'nasal_cannula',2.0,37.2,NULL,68.4,'Worsening dyspnoea on exertion','manual',DATE_SUB(NOW(),INTERVAL 31 DAY)),
(@p7, 83,141,86,22,92.2,'nasal_cannula',2.0,36.9,NULL,68.1,NULL,'manual',DATE_SUB(NOW(),INTERVAL 24 DAY)),
(@p7, 80,139,84,21,92.5,'nasal_cannula',2.0,36.7,NULL,68.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 17 DAY)),
(@p7, 84,141,86,22,92.0,'nasal_cannula',2.0,37.0,NULL,68.2,NULL,'manual',DATE_SUB(NOW(),INTERVAL 10 DAY)),
(@p7, 82,140,85,22,92.2,'nasal_cannula',2.0,36.8,NULL,68.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL  3 DAY));

-- ================================================================
--  Patient 8 — Charles Brown  (Type 2 Diabetes, 62M)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','Charles Brown','c.brown@demo.rpm',@pw,'555-201-0015');
SET @p8 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p8,'1963-02-14','male','O+',176.0,102.5,'diabetes_t2','Janet Brown','555-201-0016',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,hr_min,hr_max,systolic_min,systolic_max,diastolic_min,diastolic_max,spo2_min,rr_min,rr_max,
   temp_min,temp_max,glucose_min,glucose_max,glucose_min_t2,glucose_max_t2,glucose_min_t3,glucose_max_t3)
VALUES (@p8,50,110,90,160,60,100,95.0,10,22,35.5,38.5,70.0,220.0,60.0,280.0,50.0,350.0);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p8,'E11.9','2008-03-12','T2DM — well controlled on metformin, last HbA1c 7.2%',@added_by),
  (@p8,'E66.01','2010-09-22','Morbid obesity — BMI 33, referred to bariatric programme',@added_by),
  (@p8,'E78.5','2012-07-17','Hyperlipidaemia — on atorvastatin 40mg',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p8,9,'moderate','Severe rash and fever',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,alcohol_status,alcohol_drinks_week,exercise_level,exercise_days_week,exercise_types,diet_type,marital_status,living_situation,occupation)
VALUES (@p8,'never','occasional',3,'moderate',3,'Swimming, Walking','diabetic','married','with_partner','Warehouse supervisor');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p8, 80,142,86,17,96.8,'room_air',NULL,37.0,188.0,102.8,'Fasting','manual',DATE_SUB(NOW(),INTERVAL 86 DAY)),
(@p8, 82,145,88,17,96.5,'room_air',NULL,37.1,235.0,103.2,'Post-meal — large carb intake','manual',DATE_SUB(NOW(),INTERVAL 79 DAY)),
(@p8, 78,140,85,16,97.0,'room_air',NULL,36.8,175.0,102.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 72 DAY)),
(@p8, 84,147,89,18,96.3,'room_air',NULL,37.2,258.0,103.8,'Glucose > 250 — dose review scheduled','manual',DATE_SUB(NOW(),INTERVAL 65 DAY)),
(@p8, 79,142,86,17,96.8,'room_air',NULL,37.0,195.0,102.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 58 DAY)),
(@p8, 76,138,84,16,97.1,'room_air',NULL,36.7,168.0,102.0,'Better glycaemic control this week','manual',DATE_SUB(NOW(),INTERVAL 51 DAY)),
(@p8, 80,141,85,17,96.9,'room_air',NULL,36.9,180.0,102.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 44 DAY)),
(@p8, 83,145,87,17,96.5,'room_air',NULL,37.1,210.0,103.0,'Added evening snack — glucose affected','manual',DATE_SUB(NOW(),INTERVAL 37 DAY)),
(@p8, 77,140,85,16,97.0,'room_air',NULL,36.8,172.0,102.3,NULL,'manual',DATE_SUB(NOW(),INTERVAL 30 DAY)),
(@p8, 75,137,83,16,97.3,'room_air',NULL,36.6,158.0,101.8,'Best month yet','manual',DATE_SUB(NOW(),INTERVAL 23 DAY)),
(@p8, 78,139,84,16,97.1,'room_air',NULL,36.8,165.0,102.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 16 DAY)),
(@p8, 80,141,86,17,96.8,'room_air',NULL,37.0,178.0,102.4,NULL,'manual',DATE_SUB(NOW(),INTERVAL  9 DAY)),
(@p8, 77,138,84,16,97.0,'room_air',NULL,36.8,162.0,102.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL  2 DAY));

-- ================================================================
--  Patient 9 — Barbara Miller  (CHF + Hypertension, 79F)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','Barbara Miller','b.miller@demo.rpm',@pw,'555-201-0017');
SET @p9 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p9,'1946-10-19','female','A+',157.0,65.8,'chf,hypertension','Steven Miller','555-201-0018',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,
   hr_min,hr_max,hr_min_t2,hr_max_t2,hr_min_t3,hr_max_t3,
   systolic_min,systolic_max,systolic_min_t2,systolic_max_t2,systolic_min_t3,systolic_max_t3,
   diastolic_min,diastolic_max,
   spo2_min,spo2_min_t2,spo2_min_t3,
   rr_min,rr_max,rr_min_t2,rr_max_t2,rr_min_t3,rr_max_t3,
   temp_min,temp_max)
VALUES (@p9,
   48,95,44,105,40,115,
   90,150,85,160,80,170,
   60,90,
   92.0,90.0,88.0,
   10,24,8,28,6,32,
   35.5,38.5);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p9,'I50.9','2015-04-12','Diastolic heart failure — preserved EF, on diuretic + beta-blocker',@added_by),
  (@p9,'I10','2005-08-30','Long-standing hypertension — multi-drug regimen',@added_by),
  (@p9,'I48.91','2020-01-14','Atrial fibrillation — on anticoagulation (apixaban)',@added_by),
  (@p9,'M81.0','2018-06-20','Age-related osteoporosis — on calcium + vitamin D',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p9,1,'severe','Anaphylaxis — carries EpiPen',@added_by),
  (@p9,8,'moderate','Steven-Johnson syndrome history',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,alcohol_status,exercise_level,diet_type,marital_status,living_situation,occupation)
VALUES (@p9,'never','never','sedentary','low_sodium','widowed','nursing_home','Retired');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p9, 68,148,84,18,93.0,'room_air',  NULL,37.0,NULL,65.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 84 DAY)),
(@p9, 72,153,87,19,92.2,'room_air',  NULL,37.1,NULL,66.2,'Weight up — possible fluid retention','manual',DATE_SUB(NOW(),INTERVAL 77 DAY)),
(@p9, 78,160,90,21,91.5,'nasal_cannula',2.0,37.4,NULL,67.0,'Decompensation — IV diuresis initiated','manual',DATE_SUB(NOW(),INTERVAL 70 DAY)),
(@p9, 74,151,86,19,92.5,'nasal_cannula',2.0,37.1,NULL,66.5,'Improving post-treatment','manual',DATE_SUB(NOW(),INTERVAL 63 DAY)),
(@p9, 68,146,83,18,93.2,'room_air',  NULL,36.8,NULL,65.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 56 DAY)),
(@p9, 65,143,81,17,93.8,'room_air',  NULL,36.6,NULL,65.5,'Dry weight achieved','manual',DATE_SUB(NOW(),INTERVAL 49 DAY)),
(@p9, 70,147,84,18,93.0,'room_air',  NULL,36.9,NULL,65.9,NULL,'manual',DATE_SUB(NOW(),INTERVAL 42 DAY)),
(@p9, 74,152,86,19,92.5,'room_air',  NULL,37.0,NULL,66.1,NULL,'manual',DATE_SUB(NOW(),INTERVAL 35 DAY)),
(@p9, 71,148,84,18,93.2,'room_air',  NULL,36.8,NULL,65.7,NULL,'manual',DATE_SUB(NOW(),INTERVAL 28 DAY)),
(@p9, 67,144,82,17,93.6,'room_air',  NULL,36.7,NULL,65.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 21 DAY)),
(@p9, 69,146,83,18,93.3,'room_air',  NULL,36.8,NULL,65.7,NULL,'manual',DATE_SUB(NOW(),INTERVAL 14 DAY)),
(@p9, 72,149,85,19,92.8,'room_air',  NULL,37.0,NULL,66.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL  7 DAY)),
(@p9, 68,145,82,17,93.5,'room_air',  NULL,36.7,NULL,65.6,'Stable','manual',DATE_SUB(NOW(),INTERVAL  1 DAY));

-- ================================================================
--  Patient 10 — Richard Taylor  (COPD + Diabetes T2, 67M)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','Richard Taylor','r.taylor@demo.rpm',@pw,'555-201-0019');
SET @p10 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p10,'1958-08-11','male','O+',174.0,87.0,'copd,diabetes_t2','Sandra Taylor','555-201-0020',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,
   hr_min,hr_max,hr_min_t2,hr_max_t2,hr_min_t3,hr_max_t3,
   systolic_min,systolic_max,diastolic_min,diastolic_max,
   spo2_min,spo2_min_t2,spo2_min_t3,
   rr_min,rr_max,rr_min_t2,rr_max_t2,rr_min_t3,rr_max_t3,
   temp_min,temp_max,
   glucose_min,glucose_max,glucose_min_t2,glucose_max_t2,glucose_min_t3,glucose_max_t3)
VALUES (@p10,
   50,100,45,110,40,120,
   90,155,60,95,
   90.0,88.0,85.0,
   12,28,10,32,8,36,
   35.5,38.5,
   70.0,220.0,60.0,270.0,50.0,320.0);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p10,'J44.9','2012-05-14','COPD — GOLD Stage II, on LABA+ICS',@added_by),
  (@p10,'E11.9','2010-11-08','T2DM without complications — on metformin',@added_by),
  (@p10,'I10','2014-03-25','Hypertension — on lisinopril',@added_by),
  (@p10,'F17.210','2022-06-01','Active smoker — 30 pack-year history',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p10,30,'moderate','Seizures at high doses',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,smoking_packs_per_day,smoking_years,alcohol_status,alcohol_drinks_week,exercise_level,diet_type,marital_status,living_situation,occupation)
VALUES (@p10,'current',1.5,30,'moderate',7,'sedentary','diabetic','separated','alone','Long-haul driver');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p10, 86,145,88,24,91.8,'nasal_cannula',2.0,36.9,178.0,87.2,'Still smoking','manual',DATE_SUB(NOW(),INTERVAL 89 DAY)),
(@p10, 90,149,91,26,90.5,'nasal_cannula',2.0,37.2,195.0,87.5,'Increased dyspnoea','manual',DATE_SUB(NOW(),INTERVAL 82 DAY)),
(@p10, 94,153,94,28,88.8,'nasal_cannula',3.0,37.8,215.0,88.0,'Exacerbation — steroids + ABx course','manual',DATE_SUB(NOW(),INTERVAL 75 DAY)),
(@p10, 88,148,90,25,91.0,'nasal_cannula',2.0,37.1,188.0,87.3,'Recovering','manual',DATE_SUB(NOW(),INTERVAL 68 DAY)),
(@p10, 84,144,87,23,91.8,'nasal_cannula',2.0,37.0,175.0,87.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 61 DAY)),
(@p10, 82,142,86,23,92.0,'nasal_cannula',2.0,36.8,168.0,86.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 54 DAY)),
(@p10, 87,146,89,24,91.5,'nasal_cannula',2.0,37.1,182.0,87.2,'Glucose up — poor diet','manual',DATE_SUB(NOW(),INTERVAL 47 DAY)),
(@p10, 91,151,92,26,90.2,'nasal_cannula',2.0,37.4,220.0,87.8,'Second exacerbation — chest clinic referral','manual',DATE_SUB(NOW(),INTERVAL 40 DAY)),
(@p10, 85,145,88,24,91.5,'nasal_cannula',2.0,37.0,185.0,87.2,NULL,'manual',DATE_SUB(NOW(),INTERVAL 33 DAY)),
(@p10, 82,142,86,23,92.0,'nasal_cannula',2.0,36.9,170.0,86.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 26 DAY)),
(@p10, 79,140,85,22,92.5,'nasal_cannula',2.0,36.7,162.0,86.5,'Reducing cigarettes','manual',DATE_SUB(NOW(),INTERVAL 19 DAY)),
(@p10, 83,143,87,23,92.0,'nasal_cannula',2.0,37.0,172.0,86.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 12 DAY)),
(@p10, 80,141,86,23,92.2,'nasal_cannula',2.0,36.8,165.0,86.6,NULL,'manual',DATE_SUB(NOW(),INTERVAL  5 DAY));

-- ================================================================
--  Patient 11 — Mary Garcia  (Hypertension + Diabetes T2, 53F)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','Mary Garcia','m.garcia@demo.rpm',@pw,'555-201-0021');
SET @p11 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p11,'1972-12-03','female','B-',164.0,78.0,'hypertension,diabetes_t2','Jose Garcia','555-201-0022',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,hr_min,hr_max,
   systolic_min,systolic_max,systolic_min_t2,systolic_max_t2,systolic_min_t3,systolic_max_t3,
   diastolic_min,diastolic_max,diastolic_min_t2,diastolic_max_t2,diastolic_min_t3,diastolic_max_t3,
   spo2_min,rr_min,rr_max,temp_min,temp_max,
   glucose_min,glucose_max,glucose_min_t2,glucose_max_t2,glucose_min_t3,glucose_max_t3)
VALUES (@p11,50,110,
   90,160,85,170,80,180,
   60,100,55,110,50,115,
   95.0,10,22,35.5,38.5,
   70.0,180.0,60.0,230.0,50.0,280.0);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p11,'I10','2016-07-14','Stage 1 hypertension — on losartan',@added_by),
  (@p11,'E11.311','2020-02-20','T2DM with early retinopathy — ophthalmology review annually',@added_by),
  (@p11,'E78.5','2019-04-05','Hyperlipidaemia — lifestyle modification + statin',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p11,16,'severe','Tendinopathy and peripheral neuropathy',@added_by),
  (@p11,17,'severe','Cross-reactive fluoroquinolone allergy',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,alcohol_status,exercise_level,exercise_days_week,exercise_types,diet_type,marital_status,living_situation,occupation)
VALUES (@p11,'never','occasional','active',4,'Jogging, Yoga, Pilates','diabetic','married','with_family','Practice nurse');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p11, 70,148,91,15,97.8,'room_air',NULL,36.7,155.0,78.2,NULL,'manual',DATE_SUB(NOW(),INTERVAL 87 DAY)),
(@p11, 72,152,94,16,97.5,'room_air',NULL,36.9,168.0,78.5,'Glucose up post-holiday','manual',DATE_SUB(NOW(),INTERVAL 80 DAY)),
(@p11, 68,146,89,15,98.0,'room_air',NULL,36.6,142.0,77.8,'Restarted exercise programme','manual',DATE_SUB(NOW(),INTERVAL 73 DAY)),
(@p11, 74,154,96,16,97.3,'room_air',NULL,37.0,175.0,79.0,'BP elevated — consider dose increase','manual',DATE_SUB(NOW(),INTERVAL 66 DAY)),
(@p11, 70,149,92,15,97.8,'room_air',NULL,36.8,148.0,78.2,'Dose increased to 100mg','manual',DATE_SUB(NOW(),INTERVAL 59 DAY)),
(@p11, 67,144,88,15,98.1,'room_air',NULL,36.5,138.0,77.5,'Good response to dose increase','manual',DATE_SUB(NOW(),INTERVAL 52 DAY)),
(@p11, 69,146,90,15,97.9,'room_air',NULL,36.6,144.0,77.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 45 DAY)),
(@p11, 71,148,91,16,97.7,'room_air',NULL,36.8,152.0,78.0,NULL,'manual',DATE_SUB(NOW(),INTERVAL 38 DAY)),
(@p11, 68,143,88,15,98.1,'room_air',NULL,36.5,135.0,77.5,'Excellent adherence this month','manual',DATE_SUB(NOW(),INTERVAL 31 DAY)),
(@p11, 70,146,90,15,97.9,'room_air',NULL,36.7,142.0,77.8,NULL,'manual',DATE_SUB(NOW(),INTERVAL 24 DAY)),
(@p11, 66,141,87,14,98.3,'room_air',NULL,36.4,130.0,77.2,'Best BP/glucose readings yet','manual',DATE_SUB(NOW(),INTERVAL 17 DAY)),
(@p11, 69,144,89,15,98.0,'room_air',NULL,36.6,138.0,77.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 10 DAY)),
(@p11, 70,145,89,15,97.9,'room_air',NULL,36.7,140.0,77.6,NULL,'manual',DATE_SUB(NOW(),INTERVAL  3 DAY)),
(@p11, 68,142,88,15,98.1,'room_air',NULL,36.5,135.0,77.4,'Stable — excellent progress','manual',DATE_SUB(NOW(),INTERVAL  1 DAY));

-- ================================================================
--  Patient 12 — William Jones  (CHF, 72M)
-- ================================================================
INSERT INTO users (role,full_name,email,password_hash,phone)
VALUES ('patient','William Jones','w.jones@demo.rpm',@pw,'555-201-0023');
SET @p12 = LAST_INSERT_ID();

INSERT INTO patient_profiles
  (user_id,date_of_birth,gender,blood_type,height_cm,weight_kg,conditions,emergency_name,emergency_phone,assigned_doctor)
VALUES (@p12,'1953-05-28','male','A+',173.0,79.5,'chf','Dorothy Jones','555-201-0024',@doctor_id);

INSERT INTO alert_thresholds
  (patient_id,
   hr_min,hr_max,hr_min_t2,hr_max_t2,hr_min_t3,hr_max_t3,
   systolic_min,systolic_max,systolic_min_t2,systolic_max_t2,systolic_min_t3,systolic_max_t3,
   diastolic_min,diastolic_max,
   spo2_min,spo2_min_t2,spo2_min_t3,
   rr_min,rr_max,rr_min_t2,rr_max_t2,rr_min_t3,rr_max_t3,
   temp_min,temp_max)
VALUES (@p12,
   48,95,44,105,40,115,
   90,150,85,160,80,170,
   60,90,
   92.0,90.0,87.0,
   10,24,8,28,6,32,
   35.5,38.5);

INSERT INTO patient_comorbidities (patient_id,icd10_code,diagnosed_at,notes,added_by) VALUES
  (@p12,'I50.1','2022-01-08','Newly diagnosed LV failure — EF 30%, on guideline-directed therapy',@added_by),
  (@p12,'I25.10','2020-09-22','Ischaemic heart disease — prior CABG x3',@added_by),
  (@p12,'I48.0','2021-06-14','Paroxysmal atrial fibrillation — on antiarrhythmic + anticoagulation',@added_by),
  (@p12,'N18.2','2022-03-10','CKD Stage 2 — dose-adjusted medications',@added_by);

INSERT INTO patient_allergies (patient_id,allergy_id,severity,reaction,added_by) VALUES
  (@p12,22,'severe','Upper GI bleed — hospitalised',@added_by),
  (@p12,23,'severe','Cross-reactive NSAID allergy',@added_by);

INSERT INTO patient_social_history
  (patient_id,smoking_status,smoking_packs_per_day,smoking_years,alcohol_status,exercise_level,diet_type,marital_status,living_situation,occupation)
VALUES (@p12,'former',1.0,25,'never','sedentary','low_sodium','married','with_partner','Retired engineer');

INSERT INTO vitals
  (patient_id,heart_rate,systolic_bp,diastolic_bp,respiratory_rate,spo2,o2_device,o2_flow_rate,temperature,blood_glucose,weight_kg,notes,source,recorded_at)
VALUES
(@p12, 62,136,80,17,93.5,'room_air',  NULL,36.8,NULL,79.8,'Initial stable reading post-diagnosis','manual',DATE_SUB(NOW(),INTERVAL 80 DAY)),
(@p12, 68,140,83,18,92.8,'room_air',  NULL,37.0,NULL,80.2,'Weight up 400g — monitor','manual',DATE_SUB(NOW(),INTERVAL 73 DAY)),
(@p12, 75,146,87,20,91.5,'room_air',  NULL,37.2,NULL,81.0,'Dyspnoea on climbing stairs','manual',DATE_SUB(NOW(),INTERVAL 66 DAY)),
(@p12, 82,152,90,22,90.2,'nasal_cannula',2.0,37.5,NULL,82.0,'Decompensation — IV furosemide','manual',DATE_SUB(NOW(),INTERVAL 59 DAY)),
(@p12, 72,143,85,19,92.0,'nasal_cannula',2.0,37.1,NULL,80.8,'Responding to treatment','manual',DATE_SUB(NOW(),INTERVAL 52 DAY)),
(@p12, 65,138,81,18,93.0,'room_air',  NULL,36.8,NULL,79.8,'Back to dry weight','manual',DATE_SUB(NOW(),INTERVAL 45 DAY)),
(@p12, 63,135,80,17,93.5,'room_air',  NULL,36.7,NULL,79.5,'Stable on new regimen','manual',DATE_SUB(NOW(),INTERVAL 38 DAY)),
(@p12, 66,138,82,18,93.2,'room_air',  NULL,36.8,NULL,79.7,NULL,'manual',DATE_SUB(NOW(),INTERVAL 31 DAY)),
(@p12, 70,142,84,18,92.8,'room_air',  NULL,37.0,NULL,80.0,'Weight creeping up','manual',DATE_SUB(NOW(),INTERVAL 24 DAY)),
(@p12, 67,139,82,18,93.0,'room_air',  NULL,36.9,NULL,79.8,'Fluid restriction reinforced','manual',DATE_SUB(NOW(),INTERVAL 17 DAY)),
(@p12, 64,136,80,17,93.5,'room_air',  NULL,36.7,NULL,79.5,NULL,'manual',DATE_SUB(NOW(),INTERVAL 10 DAY)),
(@p12, 66,138,81,17,93.3,'room_air',  NULL,36.8,NULL,79.6,NULL,'manual',DATE_SUB(NOW(),INTERVAL  5 DAY)),
(@p12, 63,135,79,17,93.8,'room_air',  NULL,36.6,NULL,79.4,'Stable — consistent improvement','manual',DATE_SUB(NOW(),INTERVAL  1 DAY));

-- ================================================================
--  Seed Summary
-- ================================================================
SELECT
  u.id,
  u.full_name,
  u.email,
  pp.conditions,
  pp.blood_type,
  COUNT(DISTINCT v.id)   AS vitals,
  COUNT(DISTINCT pc.id)  AS comorbidities,
  COUNT(DISTINCT pa.id)  AS allergies
FROM users u
JOIN patient_profiles pp        ON pp.user_id  = u.id
LEFT JOIN vitals v               ON v.patient_id = u.id
LEFT JOIN patient_comorbidities pc ON pc.patient_id = u.id
LEFT JOIN patient_allergies pa     ON pa.patient_id = u.id
WHERE u.role = 'patient'
GROUP BY u.id, u.full_name, u.email, pp.conditions, pp.blood_type
ORDER BY u.id;
