<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Event;

final class Events
{
    public const EXECUTOR_CONTEXT = 'graphql.executor.context';
    public const PRE_EXECUTOR = 'graphql.pre_executor';
    public const POST_EXECUTOR = 'graphql.post_executor';
    public const ERROR_FORMATTING = 'graphql.error_formatting';
    public const TYPE_LOADED = 'graphql.type_loaded';
    public const PERSISTED_DOCUMENT_RESOLVED = 'graphql.persisted_document.resolved';
    public const PERSISTED_DOCUMENT_NOT_FOUND = 'graphql.persisted_document.not_found';
    public const PERSISTED_DOCUMENT_AD_HOC = 'graphql.persisted_document.ad_hoc';
}
