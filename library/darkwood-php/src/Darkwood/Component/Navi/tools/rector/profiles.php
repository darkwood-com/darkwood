<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Attribute\SortAttributeNamedArgsRector;
use Rector\CodeQuality\Rector\BooleanAnd\RepeatedAndNotEqualToNotInArrayRector;
use Rector\CodeQuality\Rector\BooleanNot\NegatedAndsToPositiveOrsRector;
use Rector\CodeQuality\Rector\BooleanNot\SimplifyDeMorganBinaryRector;
use Rector\CodeQuality\Rector\BooleanOr\RepeatedOrEqualToInArrayRector;
use Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector;
use Rector\CodeQuality\Rector\Class_\InlineConstructorDefaultToPropertyRector;
use Rector\CodeQuality\Rector\Class_\RemoveReadonlyPropertyVisibilityOnReadonlyClassRector;
use Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector;
use Rector\CodeQuality\Rector\Empty_\SimplifyEmptyCheckOnEmptyArrayRector;
use Rector\CodeQuality\Rector\FuncCall\ChangeArrayPushToArrayAssignRector;
use Rector\CodeQuality\Rector\FuncCall\CompactToVariablesRector;
use Rector\CodeQuality\Rector\FuncCall\RemoveSoleValueSprintfRector;
use Rector\CodeQuality\Rector\FuncCall\SingleInArrayToCompareRector;
use Rector\CodeQuality\Rector\FuncCall\SortCallLikeNamedArgsRector;
use Rector\CodeQuality\Rector\FunctionLike\SimplifyUselessVariableRector;
use Rector\CodeQuality\Rector\Identical\SimplifyBoolIdenticalTrueRector;
use Rector\CodeQuality\Rector\If_\ArrayExplicitBoolCompareRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodeQuality\Rector\If_\SimplifyIfNotNullReturnRector;
use Rector\CodeQuality\Rector\If_\SimplifyIfReturnBoolRector;
use Rector\CodeQuality\Rector\LogicalAnd\LogicalToBooleanRector;
use Rector\CodeQuality\Rector\Ternary\SimplifyTautologyTernaryRector;
use Rector\CodingStyle\Rector\ArrowFunction\ArrowFunctionDelegatingCallToFirstClassCallableRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\DeadCode\Rector\Assign\RemoveDoubleAssignRector;
use Rector\DeadCode\Rector\Assign\RemoveUnusedVariableAssignRector;
use Rector\DeadCode\Rector\Cast\RecastingRemovalRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveNullTagValueNodeRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodParameterRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessParamTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessReturnTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessUnionReturnDocblockRector;
use Rector\DeadCode\Rector\Closure\RemoveUnusedClosureVariableUseRector;
use Rector\DeadCode\Rector\Concat\RemoveConcatAutocastRector;
use Rector\DeadCode\Rector\Expression\SimplifyMirrorAssignRector;
use Rector\DeadCode\Rector\Foreach_\RemoveUnusedForeachKeyRector;
use Rector\DeadCode\Rector\If_\RemoveOverriddenAssignBeforeIfElseRector;
use Rector\DeadCode\Rector\MethodCall\RemoveNullArgOnNullDefaultParamRector;
use Rector\DeadCode\Rector\MethodCall\RemoveNullNamedArgOnNullDefaultParamRector;
use Rector\DeadCode\Rector\Plus\RemoveDeadZeroAndOneOperationRector;
use Rector\DeadCode\Rector\Property\RemoveDefaultValueFromAssignedPropertyRector;
use Rector\DeadCode\Rector\Property\RemoveUselessVarTagRector;
use Rector\DeadCode\Rector\Return_\RemoveDeadConditionAboveReturnRector;
use Rector\Doctrine\Bundle230\Rector\Class_\AddAnnotationToRepositoryRector;
use Rector\Doctrine\Orm36\Rector\MethodCall\ArbitraryJoinWithToOnRector;
use Rector\Doctrine\Orm37\Rector\Attribute\DoctrineOrderByAttributeSortDirectionRector;
use Rector\Doctrine\Orm37\Rector\MethodCall\DoctrineQueryBuilderSortDirectionRector;
use Rector\EarlyReturn\Rector\If_\RemoveAlwaysElseRector;
use Rector\Instanceof_\Rector\Ternary\FlipNegatedTernaryInstanceofRector;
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
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use Rector\TypeDeclaration\Rector\ClassLike\AddVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\ClassMethod\AddParamTypeDeclarationRector;
use Rector\TypeDeclaration\Rector\ClassMethod\AddParamTypeFromPropertyTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\BoolReturnTypeFromBooleanConstReturnsRector;
use Rector\TypeDeclaration\Rector\ClassMethod\BoolReturnTypeFromBooleanStrictReturnsRector;
use Rector\TypeDeclaration\Rector\ClassMethod\NarrowObjectReturnTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnNeverTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromReturnDirectArrayRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromReturnNewRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictConstantReturnRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictNativeCallRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictNewArrayRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictParamRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictTypedCallRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictTypedPropertyRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnUnionTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\StrictArrayParamDimFetchRector;
use Rector\TypeDeclaration\Rector\ClassMethod\StringReturnTypeFromStrictStringReturnsRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrayAnyAllClosureParamTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrayFunctionClosureParamTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrowFunctionParamArrayWhereDimFetchRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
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
        'type-closures' => [
            AddArrowFunctionReturnTypeRector::class,
            AddArrayFunctionClosureParamTypeRector::class,
            AddArrayAnyAllClosureParamTypeRector::class,
            AddArrowFunctionParamArrayWhereDimFetchRector::class,
        ],
        'phpdoc-cleanup' => [
            RemoveUselessParamTagRector::class,
            RemoveUselessReturnTagRector::class,
            RemoveNullTagValueNodeRector::class,
            RemoveUselessVarTagRector::class,
            RemoveUselessUnionReturnDocblockRector::class,
        ],
        'object-checks' => [
            ExplicitNullableObjectInstanceRector::class,
            FlipNegatedTernaryInstanceofRector::class,
        ],
        'dead-code-private' => [
            RemoveUnusedPrivateMethodParameterRector::class,
            RemoveUnusedClosureVariableUseRector::class,
        ],
        'strict-types' => [
            SafeDeclareStrictTypesRector::class,
        ],
        'public-signatures' => [
            ReturnTypeFromStrictTypedCallRector::class,
            ReturnTypeFromStrictNativeCallRector::class,
            ReturnTypeFromStrictNewArrayRector::class,
            StringReturnTypeFromStrictStringReturnsRector::class,
            ReturnTypeFromReturnNewRector::class,
            ReturnTypeFromReturnDirectArrayRector::class,
            ReturnTypeFromStrictConstantReturnRector::class,
            ReturnTypeFromStrictParamRector::class,
            BoolReturnTypeFromBooleanStrictReturnsRector::class,
            BoolReturnTypeFromBooleanConstReturnsRector::class,
            ReturnTypeFromStrictTypedPropertyRector::class,
            AddVoidReturnTypeWhereNoReturnRector::class,
            NarrowObjectReturnTypeRector::class,
        ],
        'casts' => [
            RecastingRemovalRector::class,
        ],
        'comparisons' => [
            RepeatedOrEqualToInArrayRector::class,
        ],
        'compact' => [
            CompactToVariablesRector::class,
        ],
        'null-defaults' => [
            RemoveNullArgOnNullDefaultParamRector::class,
        ],
        'property-parameters' => [
            AddParamTypeFromPropertyTypeRector::class,
        ],
        'variables' => [
            SimplifyUselessVariableRector::class,
            RemoveUnusedVariableAssignRector::class,
        ],
        'property-defaults' => [
            RemoveDefaultValueFromAssignedPropertyRector::class,
        ],
        'named-arguments' => [
            SortCallLikeNamedArgsRector::class,
        ],
        'concatenation' => [
            RemoveConcatAutocastRector::class,
        ],
        'boolean-operators' => [
            LogicalToBooleanRector::class,
        ],
        'overwritten-assignments' => [
            RemoveOverriddenAssignBeforeIfElseRector::class,
        ],
        'array-parameters' => [
            StrictArrayParamDimFetchRector::class,
        ],
        'named-null-defaults' => [
            RemoveNullNamedArgOnNullDefaultParamRector::class,
        ],
        'empty-arrays' => [
            SimplifyEmptyCheckOnEmptyArrayRector::class,
        ],
        'directory-paths' => [
            DirnameDirConcatStringToDirectStringPathRector::class,
        ],
        'dead-conditions' => [
            RemoveDeadConditionAboveReturnRector::class,
        ],
        'constructor-defaults' => [
            InlineConstructorDefaultToPropertyRector::class,
        ],
        'exception-chains' => [
            ThrowWithPreviousExceptionRector::class,
        ],
        'negative-comparisons' => [
            RepeatedAndNotEqualToNotInArrayRector::class,
        ],
        'single-comparisons' => [
            SingleInArrayToCompareRector::class,
        ],
        'neutral-operations' => [
            RemoveDeadZeroAndOneOperationRector::class,
        ],
        'union-returns' => [
            ReturnUnionTypeRector::class,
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
    'sets' => [
        'set-code-quality' => 'codeQuality',
        'set-dead-code' => 'deadCode',
        'set-type-declarations' => 'typeDeclarations',
    ],
];
