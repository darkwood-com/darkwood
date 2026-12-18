<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Attribute\SortAttributeNamedArgsRector;
use Rector\CodeQuality\Rector\BooleanNot\NegatedAndsToPositiveOrsRector;
use Rector\CodeQuality\Rector\BooleanNot\SimplifyDeMorganBinaryRector;
use Rector\CodeQuality\Rector\Class_\RemoveReadonlyPropertyVisibilityOnReadonlyClassRector;
use Rector\CodeQuality\Rector\FuncCall\ChangeArrayPushToArrayAssignRector;
use Rector\CodeQuality\Rector\FuncCall\RemoveSoleValueSprintfRector;
use Rector\CodeQuality\Rector\Identical\SimplifyBoolIdenticalTrueRector;
use Rector\CodeQuality\Rector\If_\ArrayExplicitBoolCompareRector;
use Rector\CodeQuality\Rector\If_\SimplifyIfNotNullReturnRector;
use Rector\CodeQuality\Rector\If_\SimplifyIfReturnBoolRector;
use Rector\CodeQuality\Rector\Ternary\SimplifyTautologyTernaryRector;
use Rector\CodingStyle\Rector\ArrowFunction\ArrowFunctionDelegatingCallToFirstClassCallableRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\DeadCode\Rector\Assign\RemoveDoubleAssignRector;
use Rector\DeadCode\Rector\Expression\SimplifyMirrorAssignRector;
use Rector\DeadCode\Rector\Foreach_\RemoveUnusedForeachKeyRector;
use Rector\Doctrine\Bundle230\Rector\Class_\AddAnnotationToRepositoryRector;
use Rector\Doctrine\Orm36\Rector\MethodCall\ArbitraryJoinWithToOnRector;
use Rector\Doctrine\Orm37\Rector\Attribute\DoctrineOrderByAttributeSortDirectionRector;
use Rector\Doctrine\Orm37\Rector\MethodCall\DoctrineQueryBuilderSortDirectionRector;
use Rector\EarlyReturn\Rector\If_\RemoveAlwaysElseRector;
use Rector\Php54\Rector\Array_\LongArrayToShortArrayRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php70\Rector\FuncCall\MultiDirnameRector;
use Rector\Php70\Rector\MethodCall\ThisCallOnStaticMethodToStaticCallRector;
use Rector\Php70\Rector\StmtsAwareInterface\IfIssetToCoalescingRector;
use Rector\Php71\Rector\TryCatch\MultiExceptionCatchRector;
use Rector\Php74\Rector\Assign\NullCoalescingOperatorRector;
use Rector\Php74\Rector\If_\IfToNullCoalescingAssignRector;
use Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector;
use Rector\Php80\Rector\Catch_\RemoveUnusedVariableInCatchRector;
use Rector\Php80\Rector\Class_\AnnotationToAttributeRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php80\Rector\Class_\StringableForToStringRector;
use Rector\Php80\Rector\FuncCall\ClassOnObjectRector;
use Rector\Php80\Rector\NotIdentical\StrContainsRector;
use Rector\Php80\Rector\Ternary\TernaryToNullsafeCoalesceRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\Php82\Rector\Class_\ReadOnlyClassRector;
use Rector\Php83\Rector\Class_\ReadOnlyAnonymousClassRector;
use Rector\Php83\Rector\ClassConst\AddTypeToConstRector;
use Rector\Php84\Rector\Foreach_\ForeachToArrayAllRector;
use Rector\Php84\Rector\Foreach_\ForeachToArrayAnyRector;
use Rector\Php84\Rector\Foreach_\ForeachToArrayFindRector;
use Rector\Php84\Rector\FuncCall\AddEscapeArgumentRector;
use Rector\Php85\Rector\ArrayDimFetch\ArrayFirstLastRector;
use Rector\Php85\Rector\FuncCall\OrdSingleByteRector;
use Rector\Php85\Rector\Property\AddOverrideAttributeToOverriddenPropertiesRector;
use Rector\Php86\Rector\FuncCall\MinMaxToClampRector;
use Rector\Symfony\Symfony44\Rector\ClassMethod\ConsoleExecuteReturnIntRector;
use Rector\Symfony\Symfony51\Rector\ClassMethod\CommandConstantReturnCodeRector;
use Rector\Symfony\Symfony52\Rector\Attribute\EmailModeToConstantRector;
use Rector\Symfony\Symfony61\Rector\Attribute\RouteRequirementStringToConstantRector;
use Rector\Symfony\Symfony61\Rector\Class_\CommandConfigureToAttributeRector;
use Rector\Symfony\Symfony63\Rector\Class_\ParamAndEnvAttributeRector;
use Rector\Symfony\Symfony73\Rector\Class_\CommandHelpToAttributeRector;
use Rector\Symfony\Symfony80\Rector\Class_\NarrowRateLimiterFactoryAutowiringTypeRector;
use Rector\Symfony\Symfony80\Rector\Class_\RemoveEraseCredentialsRector;
use Rector\Symfony\Symfony82\Rector\Class_\RouteLoaderInterfaceToAttributeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\AddParamTypeDeclarationRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnNeverTypeRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector;
use Rector\Visibility\Rector\ClassMethod\ExplicitPublicClassMethodRector;

// Only safe rules may write. Reviewed rules retain the version checks of the upgrade sets.
return [
    'safe' => [
        NegatedAndsToPositiveOrsRector::class,
        SimplifyDeMorganBinaryRector::class,
        SimplifyIfReturnBoolRector::class,
        RemoveAlwaysElseRector::class,
    ],
    'groups' => [
        'quality' => [
            SortAttributeNamedArgsRector::class,
            ChangeArrayPushToArrayAssignRector::class,
            RemoveSoleValueSprintfRector::class,
            ArrayExplicitBoolCompareRector::class,
            SimplifyIfNotNullReturnRector::class,
            SimplifyTautologyTernaryRector::class,
        ],
        'dead-code' => [
            RemoveReadonlyPropertyVisibilityOnReadonlyClassRector::class,
            SimplifyBoolIdenticalTrueRector::class,
            RemoveDoubleAssignRector::class,
            SimplifyMirrorAssignRector::class,
            RemoveUnusedForeachKeyRector::class,
        ],
        'closure-types' => [
            AddClosureVoidReturnTypeWhereNoReturnRector::class,
            ClosureReturnTypeRector::class,
        ],
    ],
    'reviewed' => [
        ArrowFunctionDelegatingCallToFirstClassCallableRector::class,
        FunctionFirstClassCallableRector::class,
        AddAnnotationToRepositoryRector::class,
        ArbitraryJoinWithToOnRector::class,
        DoctrineOrderByAttributeSortDirectionRector::class,
        DoctrineQueryBuilderSortDirectionRector::class,
        LongArrayToShortArrayRector::class,
        StringClassNameToClassConstantRector::class,
        MultiDirnameRector::class,
        ThisCallOnStaticMethodToStaticCallRector::class,
        IfIssetToCoalescingRector::class,
        MultiExceptionCatchRector::class,
        NullCoalescingOperatorRector::class,
        IfToNullCoalescingAssignRector::class,
        RestoreDefaultNullToNullableTypePropertyRector::class,
        RemoveUnusedVariableInCatchRector::class,
        AnnotationToAttributeRector::class,
        ClassPropertyAssignToConstructorPromotionRector::class,
        StringableForToStringRector::class,
        ClassOnObjectRector::class,
        StrContainsRector::class,
        TernaryToNullsafeCoalesceRector::class,
        ReadOnlyPropertyRector::class,
        ReadOnlyClassRector::class,
        AddTypeToConstRector::class,
        ReadOnlyAnonymousClassRector::class,
        ForeachToArrayAllRector::class,
        ForeachToArrayAnyRector::class,
        ForeachToArrayFindRector::class,
        AddEscapeArgumentRector::class,
        ArrayFirstLastRector::class,
        OrdSingleByteRector::class,
        AddOverrideAttributeToOverriddenPropertiesRector::class,
        MinMaxToClampRector::class,
        ConsoleExecuteReturnIntRector::class,
        CommandConstantReturnCodeRector::class,
        EmailModeToConstantRector::class,
        RouteRequirementStringToConstantRector::class,
        CommandConfigureToAttributeRector::class,
        ParamAndEnvAttributeRector::class,
        CommandHelpToAttributeRector::class,
        NarrowRateLimiterFactoryAutowiringTypeRector::class,
        RemoveEraseCredentialsRector::class,
        RouteLoaderInterfaceToAttributeRector::class,
        AddParamTypeDeclarationRector::class,
        ReturnNeverTypeRector::class,
        ExplicitPublicClassMethodRector::class,
    ],
    'experimental' => ['codeQuality' => true, 'deadCode' => true, 'typeDeclarations' => true],
];
