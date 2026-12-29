# Ch 01: Overview

## 1. What is Heurist ?

Heurist website : [https://heurist.huma-num.fr/heurist/startup/](https://heurist.huma-num.fr/heurist/startup/)

##### <span style="color: rgb(34, 34, 34);">In a nutshell</span>

<span style="color: rgb(34, 34, 34);">Heurist is a mature, web-based, open-source data management platform which can be configured and managed without programming, allowing researchers to build fully functioning applications rapidly with little or no technical support. It allows data structures to evolve as needs change while maintaining full backwards compatibility (since 2009) and easy portability between servers. It provides comprehensive access control, extensive functionality for manipulation and visualisation of data, an open API, data feeds and export formats for analytical tools, backup archiving and a web site builder for private or public dissemination. It is available on free, centrally maintained public servers or can be installed locally. Developed originally at the Archaeological Computing Laboratory, University of Sydney, it is now maintained by a non-profit association and used widely across a broad range of Humanities disciplines.</span>

##### Specific reasons for using Heurist

- Developed by and for Humanities research in collaboration with hundreds of research projects
- Not tied to any specific project or type of data, handles a broad range of Humanities projects\*
- Entrusts development and management of databases to the user rather than the IT priesthood
- Quick set up of complex interlinked databases typical of the Humanities, without programming
- Iterative changes to database structure without corrupting or rebuilding existing data
- Wide range of data import, export and analysis/visualisation functions
- Stable CMS web sites generated and stored as an integral part of the database
- Free and Open Source on GitHub, all data rely on MySQL in a comprehensively documented format
- Generates instant archive packages in XML and standard SQL with internal documentation
- Designed for low cost centralized maintenance shared by many projects
- Humanities-knowledgeable core team and community of users

*\* No one system can do everything. Heurist is a generic system designed around the needs of a broad cohort of Humanities projects needing rich interlinked data and metadata databases. It cannot be expected to provide all the domain-specific features of tools such as text analysis, on-site archaeological recording or spatial analysis, but it may still provide a means of collecting and managing data which is later fed into specific analysis tools such as R, QGis, Gephi, TAPOR etc. \**

##### Completeness and Sustainability

Many systems provide basic functionality in the core product and depend on plugins or links to external systems for quite common functions such as field formatting for data entry or export of common file types. This is a recipe for disaster. For example Drupal has more than 40,000 modules many of which only apply to specific versions, have not been completed to usable condition or no longer work.

Heurist aims to provide a single, integrated and relatively complete environment for data management which can be centrally developed and maintained; as long as this environment is properly maintained (nearly) all applications and websites should continue to work correctly.

## 2. Learning Resources

This document aims to give a reasonably concise but comprehensive narrative of Heurist functionality in an order that corresponds as far as possible with a typical engagement with Heurist. We particularly recommend the introductory training videos on the project website.

### 2.1 **Website**

There are a range of learning resources, FAQs and links to exemplar projects on the [Heurist Network website](http://HeuristNetwork.org):

[![image.png](https://docs.heuristref.net/uploads/images/gallery/2026-07/scaled-1680-/4Q0image.png)](https://docs.heuristref.net/uploads/images/gallery/2026-07/4Q0image.png)

### 2.2 **Online help**

Our online help, delivered from a Heurist database via the Heurist CMS, is available [here](https://heuristref.net/Heurist_Help_System). Most of this material has been incorporated into this user manual and updated.

As of Jan 2027 the onlien help has not been updated for at least 3 years; we expect to replace it completely within a few months.

### 2.3 **Tutorial videos**

A series of 8 (as at Jan 2024) tutorial videos have been created by Dr Michael Falk, now University of Melbourne. These are available in the Learn section of the Heurist Network website [here](https://www.youtube.com/watch?v=-lRjmkpQh4g&list=PLnpUV3fVROXjO_FFDb8K4L6UoQfnhVkqQ).

The videos are accompanied by a text and annotated images which describes the steps to follow through using training data. These texts and images have been used as a basis for some sections of the current document.

### 2.4 **Exemplary websites**

Annotated examples of Heurist-generated websites are on the [Featured Projects page](https://heuristnetwork.org/featured-projects/).

Additional projects can be accessed through the [Projects Search page](https://heuristref.net/Heurist_Contacts/web/5417/10669) (Exemplar Projects)

### 2.5 **FAQ** 

The [FAQ](https://heuristref.net/Heurist_Contacts/web/5417/10718) gathers a set of answers to commonly asked questions. It was created pre 2020, and would no longer cover all the frequently asked questions, but the answers are generally still valid.

An alternative solution is to ask an AI such as ChatGPT, Claude or Gemini.

### 2.6 Using **AI**

As of Jan 2027 we are working on training a model to provide more informed Heurist advice and, more specifically, generation of database structure through an AI prompting system. Other developments underway are preparing data for import and the design of websites. This is already within the reach of any confident researcher, but we aim to encapsulate these capabilities to make them easier.

AI can already be used very effectively to help write custom report formats. See for example this page generated by Dr Nicolas Richard, CNRS : [Example custom page generated with help of AI](https://heurist.huma-num.fr/heurist/?db=CAPRICORNE&w=all&template=Pilcomayo.tpl&mode=html&q=ids%3A195952).

Refer your AI to the latest updates on [https://github.com/HeuristNetwork/heurist](https://github.com/HeuristNetwork/heurist), to Chapters 8 and 9 of this manual, and the the documentation for the Smarty templating system [https://www.smarty.net/](https://www.smarty.net/)