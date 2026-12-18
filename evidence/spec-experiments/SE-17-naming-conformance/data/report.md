| Rule | Conforming | Threshold |
| --- | ---: | ---: |
| H17a boolean methods start with a §16.1 prefix | 44.9% (804/1,790) | 85% |
| H17b boolean properties start with a §16.1 prefix | 17.2% (77/448) | 85% |
| H17c exception classes end in `Exception` | 96.8% (333/344) | 95% |
| H17d event classes end in a past participle | 90.5% (67/74) | 80% |
| H17e `Manager`/`Helper`/`Util` classes | 2 | 0 |
| H17e accessors over stored state | 38 | 0 |

Boolean methods counted by distinct name: 48.3% (451/934).

First words of boolean methods outside §16.1, the 20 most frequent:

| First word | Methods | Distinct names | Example |
| --- | ---: | ---: | --- |
| `supports` | 92 | 14 | `supports` |
| `validate` | 58 | 1 | `validate` |
| `remove` | 30 | 2 | `remove` |
| `requires` | 25 | 9 | `requiresAction` |
| `exists` | 22 | 3 | `exists` |
| `write` | 21 | 4 | `write` |
| `equivalent` | 20 | 2 | `equivalent` |
| `accepts` | 19 | 12 | `accepts` |
| `set` | 18 | 4 | `set` |
| `delete` | 18 | 4 | `delete` |
| `try` | 16 | 4 | `tryAdvisoryLock` |
| `flush` | 16 | 1 | `flush` |
| `bool` | 16 | 4 | `bool` |
| `matches` | 15 | 4 | `matches` |
| `contains` | 15 | 5 | `contains` |
| `passes` | 15 | 2 | `passes` |
| `same` | 14 | 13 | `same` |
| `equals` | 13 | 1 | `equals` |
| `ping` | 12 | 1 | `ping` |
| `allows` | 12 | 8 | `allows` |

Of the 986 boolean methods outside §16.1, 359 start with a verb in the third person singular (36%).

Exploratory, added after the data: the kind of word that starts each boolean name.

| Kind of first word | Methods | Properties |
| --- | ---: | ---: |
| §16.1 prefix | 44.9% (804/1,790) | 17.2% (77/448) |
| verb, third person (`contains`) | 20.1% (359/1,790) | 3.1% (14/448) |
| past participle (`supported`) | 4.4% (78/1,790) | 21.7% (97/448) |
| adjective (`equivalent`) | 7.5% (135/1,790) | 16.1% (72/448) |
| verb, base form (`remove`) | 18.4% (330/1,790) | 21.9% (98/448) |
| other | 4.7% (84/1,790) | 20.1% (90/448) |

First words of boolean properties outside §16.1:

| First word | Properties |
| --- | ---: |
| `required` | 10 |
| `decorated` | 8 |
| `nullable` | 8 |
| `record` | 7 |
| `require` | 6 |
| `track` | 6 |
| `closed` | 5 |
| `unique` | 5 |
| `deprecated` | 5 |
| `returns` | 5 |
| `success` | 4 |
| `interactive` | 4 |

Exception classes not ending in `Exception`:

- `KaririCode\Authenticator\Exception\DiagnosticText` (authenticator)
- `KaririCode\Configurator\Event\ConfigLoadError` (configurator)
- `KaririCode\Database\Event\ConnectionError` (database)
- `KaririCode\Exception\CodeBlock` (exception)
- `KaririCode\Exception\ErrorCodeTable` (exception)
- `KaririCode\Exception\Failure` (exception)
- `KaririCode\Framework\Core\Preparation\PreparationError` (framework)
- `KaririCode\Framework\Core\State\ProcessingError` (framework)
- `KaririCode\GraphQL\Core\Error\GraphQLError` (graphql)
- `KaririCode\Parser\Parser\ResourceExhausted` (parser)
- `KaririCode\Validator\Core\Result\ValidationError` (validator)

Event classes: 74, of which 17 end in `Event`. Not in the past tense:

- `KaririCode\Authenticator\Event\EventSink` (authenticator)
- `KaririCode\Configurator\Event\ConfigLoadError` (configurator)
- `KaririCode\Database\Event\ConnectionError` (database)
- `KaririCode\I18n\Event\TranslationMissing` (i18n)
- `KaririCode\ORM\Event\DomainEventPublisher` (orm)
- `KaririCode\Sse\Event\EventSerializer` (sse)
- `KaririCode\Sse\Event\SseEvent` (sse)

Classes with `Manager`, `Helper` or `Util`:

- `KaririCode\Container\Helpers\ReflectionUtilsTrait` (container)
- `KaririCode\Contract\Logging\LoggingManager` (contract)

Accessors over stored state:

- `KaririCode\Cache\Integration\Psr6CacheItem::getKey()` (cache, `Integration/Psr6CacheItem.php`:52)
- `KaririCode\ClassDiscovery\Core\Result\DiscoveryResult::getClasses()` (class-discovery, `Core/Result/DiscoveryResult.php`:38)
- `KaririCode\ClassDiscovery\Core\Result\DiscoveryResult::getErrors()` (class-discovery, `Core/Result/DiscoveryResult.php`:77)
- `KaririCode\ClassDiscovery\Core\Result\DiscoveryResult::getScanDuration()` (class-discovery, `Core/Result/DiscoveryResult.php`:82)
- `KaririCode\Container\Bindings\BindingRegistry::getBindings()` (container, `Bindings/BindingRegistry.php`:104)
- `KaririCode\Container\Bindings\BindingRegistry::getSingletons()` (container, `Bindings/BindingRegistry.php`:113)
- `KaririCode\Container\Instances\InstanceStore::getInstances()` (container, `Instances/InstanceStore.php`:111)
- `KaririCode\Container\Instances\InstanceStore::getAliases()` (container, `Instances/InstanceStore.php`:120)
- `KaririCode\Container\Resolution\Resolvers\DependencyInjectionResolver::getInstanceStore()` (container, `Resolution/Resolvers/DependencyInjectionResolver.php`:159)
- `KaririCode\Container\Resolution\Resolvers\DependencyInjectionResolver::getBindingRegistry()` (container, `Resolution/Resolvers/DependencyInjectionResolver.php`:165)
- `KaririCode\Container\Resolution\Resolvers\DependencyInjectionResolver::getDecoratorRegistry()` (container, `Resolution/Resolvers/DependencyInjectionResolver.php`:171)
- `KaririCode\Contract\Processor\Attribute\BaseProcessorAttribute::getProcessors()` (contract, `Processor/Attribute/BaseProcessorAttribute.php`:52)
- `KaririCode\Http\Core\Message\MessageState::getProtocolVersion()` (http, `Core/Message/MessageState.php`:52)
- `KaririCode\Http\Core\Message\MessageState::getHeaders()` (http, `Core/Message/MessageState.php`:72)
- `KaririCode\Http\Core\Message\MessageState::getBody()` (http, `Core/Message/MessageState.php`:129)
- `KaririCode\Http\Core\Message\RequestLine::getMethod()` (http, `Core/Message/RequestLine.php`:73)
- `KaririCode\Http\Core\Message\RequestLine::getUri()` (http, `Core/Message/RequestLine.php`:90)
- `KaririCode\Http\Core\Message\Response::getStatusCode()` (http, `Core/Message/Response.php`:65)
- `KaririCode\Http\Core\Message\Response::getReasonPhrase()` (http, `Core/Message/Response.php`:78)
- `KaririCode\Http\Core\Message\ServerRequest::getServerParams()` (http, `Core/Message/ServerRequest.php`:116)
- `KaririCode\Http\Core\Message\ServerRequest::getCookieParams()` (http, `Core/Message/ServerRequest.php`:125)
- `KaririCode\Http\Core\Message\ServerRequest::getQueryParams()` (http, `Core/Message/ServerRequest.php`:146)
- `KaririCode\Http\Core\Message\ServerRequest::getUploadedFiles()` (http, `Core/Message/ServerRequest.php`:167)
- `KaririCode\Http\Core\Message\ServerRequest::getParsedBody()` (http, `Core/Message/ServerRequest.php`:189)
- `KaririCode\Http\Core\Message\ServerRequest::getAttributes()` (http, `Core/Message/ServerRequest.php`:219)
- `KaririCode\Http\Core\Message\UploadedFile::getSize()` (http, `Core/Message/UploadedFile.php`:116)
- `KaririCode\Http\Core\Message\UploadedFile::getError()` (http, `Core/Message/UploadedFile.php`:122)
- `KaririCode\Http\Core\Message\UploadedFile::getClientFilename()` (http, `Core/Message/UploadedFile.php`:128)
- `KaririCode\Http\Core\Message\UploadedFile::getClientMediaType()` (http, `Core/Message/UploadedFile.php`:134)
- `KaririCode\Http\Core\Message\Uri::getScheme()` (http, `Core/Message/Uri.php`:94)
- `KaririCode\Http\Core\Message\Uri::getUserInfo()` (http, `Core/Message/Uri.php`:113)
- `KaririCode\Http\Core\Message\Uri::getHost()` (http, `Core/Message/Uri.php`:119)
- `KaririCode\Http\Core\Message\Uri::getPath()` (http, `Core/Message/Uri.php`:131)
- `KaririCode\Http\Core\Message\Uri::getQuery()` (http, `Core/Message/Uri.php`:137)
- `KaririCode\Http\Core\Message\Uri::getFragment()` (http, `Core/Message/Uri.php`:143)
- `KaririCode\Observability\Core\FrozenClock::setNow()` (observability, `Core/FrozenClock.php`:68)
- `KaririCode\ORM\Core\Behavior\BehaviorRegistry::setActorId()` (orm, `Core/Behavior/BehaviorRegistry.php`:55)
- `KaririCode\ProcessorPipeline\Core\Pipeline\Pipeline::getProcessors()` (processor-pipeline, `Core/Pipeline/Pipeline.php`:874)

Interfaces and the `Interface` suffix (E-043):

| Where | Interfaces | Suffixed |
| --- | ---: | ---: |
| `KaririCode\Contract` | 92 | 2.2% (2/92) |
| component-local | 351 | 0.0% (0/351) |
