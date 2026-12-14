<p align="center">
  <a href="https://github.com/matyo91/flow-live">
    <img src="assets/images/logo.png" width="auto" height="128px" alt="Flow">
  </a>
</p>

## Installation

Flow Live requires PHP 8.6 with OpenSwoole and Symfony 8.2. Install the locked dependencies from the project directory.

```bash
composer install
```

## Usage

### Run Flow exemples

```
bin/console app:flow-exemples
```

### Run CarbonImage

For more details on the CarbonImage functionality, please visit: [https://blog.darkwood.com/article/automatiser-la-creation-de-screenshots-de-code-avec-carbon-now](https://blog.darkwood.com/article/automatiser-la-creation-de-screenshots-de-code-avec-carbon-now)

```
bin/console app:carbon-image
```

### Scrap pages

For more details on the CarbonImage functionality, please visit: [https://blog.darkwood.com/article/scrape-les-sites-de-maniere-efficace](https://blog.darkwood.com/article/scrape-les-sites-de-maniere-efficace)

```
bin/console app:scrap
```

### Gyroscops

Flow as a container for PHP-ETL, for more details, please visit: [https://php-etl.github.io/documentation/](https://php-etl.github.io/documentation/)

```
bin/console app:php-etl
```

### Wave Function Collapse

For more details on Wave Function Collapse, please visit: [https://blog.darkwood.com/article/wave-function-collapse](https://blog.darkwood.com/article/wave-function-collapse)

Inspired by
- https://github.com/CodingTrain/Wave-Function-Collapse
- https://github.com/FeatheredSnek/phpwfc

```
bin/console app:wave-function-collapse
```

## Symfony Certification

For details on certification, please visit [https://certification.symfony.com](https://certification.symfony.com)

Symfony AI stores separate indexes for each certification and model under the application cache. Existing LLPhant indexes are left untouched and cannot be loaded by this version. Set GITHUB_API_TOKEN for the documentation client. The default OpenAI mode needs OPENAI_API_KEY and uses text-embedding-3-small with gpt-4o-mini. Both indexing and questions can incur API charges.

For local inference, start Ollama on localhost:11434 with llama3.2 and nomic-embed-text available. The initial import still downloads documentation from external sites. Use --scrap=1 explicitly to build or refresh the selected index. Clearing the application cache can require another import.

    php bin/console app:symfony-certification symfony7 --model=llama3.2 --scrap=1
    php bin/console app:symfony-certification symfony7 --model=llama3.2

## License

Live Flow is released under the MIT License.
