# AI-Based-Preventive-Healthcare-Decision-Support-System
Yap Ern Tong: Diabetes Risk Prediction and Monitoring System

Lee Wei Quan: Personalized Health Recommendation and Education System

## Technical Stack and Rationale

The shared AI-Based Preventive Healthcare Decision Support System will use a single web application to integrate the Health Risk Prediction and Monitoring System with the Personalized Health Recommendation and Education System. The following technologies form the selected working direction for development.

| System part | Technology | Reason for selection |
|---|---|---|
| Main web application | Laravel (PHP) | Laravel provides the structure for the shared application, including routes, controllers, data validation, database access and business logic. Keeping both subsystems in one application will make integration easier to manage. |
| User interface | Blade, HTML, CSS and JavaScript | Blade is Laravel’s templating system. It allows the application to display dynamic data inside standard HTML pages. HTML, CSS and JavaScript will still be used to structure, style and add interactions to the interface. |
| Database | MySQL | MySQL will store shared user records and structured system data, including health assessments and prediction results. Both subsystems must use the same database design and agreed identifiers. |
| Machine-learning development | Python and scikit-learn | Python and scikit-learn will be used to preprocess the selected dataset, train and evaluate candidate supervised-learning models, and prepare the selected model for prediction. |
| Machine-learning connection | Flask API | A small Flask service will provide an interface for the Laravel application to request a prediction from the Python model. This keeps the model code separate from the main web application. |
| Data exchange | JSON over HTTP | Laravel will send the validated prediction inputs to the Flask service in JSON format. The service will return the estimated prediction result in JSON format. |
| Code editor and version control | Visual Studio Code and Git | Visual Studio Code will be used for development. Git will track changes and support collaboration through the project repository. |

### High-Level Data Flow

1. The user submits health information through the Laravel web application.
2. Laravel validates the submitted information and stores the assessment in MySQL.
3. Laravel sends the required prediction inputs to the Flask service.
4. The Flask service applies the saved preprocessing steps and trained model, then returns an estimated result.
5. Laravel stores the prediction result and displays it to the authorised user.
6. The shared application makes the approved risk result available to the recommendation and education functions.

Laravel will manage access to the shared database. The Flask service will receive only the data needed to generate a prediction and will return the result to Laravel; it will not connect directly to MySQL. Prediction records should be linked to the relevant user and assessment using unique identifiers rather than names alone.

### Module Responsibilities

The Health Risk Prediction and Monitoring System will manage health assessment data, prediction processing, prediction history, monitoring, visualisation, reports and follow-up functions.

The Personalized Health Recommendation and Education System will manage its assigned authentication, personalised recommendation and health-education functions. The two subsystems will use agreed shared user identifiers and exchange the minimum data needed for integration. Detailed diet and exercise plans and education-content management will remain within the recommendation and education subsystem.

Signed-in users can view, print, and download a PDF health report for a chosen assessment-date range. The dashboard and report include the signed-in user's saved measurements and one selected prototype-model result per assessment, without displaying the model name. Candidate comparison and selection details are available only to administrators on the tutor-facing evaluation page. New assessments create a completion notification and, when the measured threshold rule is eligible and met, a non-diagnostic higher-estimated-likelihood alert. Opt-in health-update reminders use a configurable 30-day default interval. Existing historical prediction rows remain unchanged.

### Scope and Safety

The system is an undergraduate preventive-health decision-support prototype. It will present outputs as estimated risk information, not as a medical diagnosis or a replacement for professional healthcare advice. Prediction results will depend on the selected dataset, its features, input accuracy and model evaluation.

The current diabetes prototype uses the Pima Indians Diabetes dataset, whose participants are Pima Indian women aged 21 and older. Its training population is limited to that cohort, and the model's applicability to other populations has not been established. The model output is experimental and must not be presented as a medically validated risk or diagnosis.

The disease target and corresponding assessment features must be confirmed before the prediction form, database fields and model are finalised. The current report uses broad lifestyle-related-disease wording, while the moderator’s feedback suggests focusing on a specific health condition. The selected target must be consistent across the report, dataset, application and model.

### Development Approach

Development will proceed incrementally:

1. Establish the shared application foundation and user identifiers.
2. Implement health-data entry, validation, storage and retrieval.
3. Develop and evaluate the prediction pipeline, then connect it to the application.
4. Add prediction history, monitoring and follow-up functions.
5. Add dashboards and reports, then test the end-to-end shared workflow.

The exact framework, database configuration and integration fields should be recorded in the repository and shared by both developers before related features are implemented.
