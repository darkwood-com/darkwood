<?php

declare(strict_types=1);

namespace App\Tests;

use App\Controller\ApiController;
use App\Entity\ArticleTranslation;
use App\Repository\ArticleTranslationRepository;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

final class ArticleImageUploadTest extends TestCase
{
    public function testFailedUploadsAreRejectedBeforeMimeDetection(): void
    {
        $repository = self::createStub(ArticleTranslationRepository::class);
        $repository->method('find')->willReturn(new ArticleTranslation());
        $controller = (new ReflectionClass(ApiController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($controller, 'articleTranslationRepository'))->setValue($controller, $repository);

        foreach ([UPLOAD_ERR_INI_SIZE => 413, UPLOAD_ERR_FORM_SIZE => 413, UPLOAD_ERR_PARTIAL => 400, UPLOAD_ERR_NO_FILE => 400] as $error => $status) {
            $file = new UploadedFile('', 'cover.jpg', 'image/jpeg', $error, true);
            $request = Request::create('/', 'POST', files: ['image' => $file]);
            self::assertSame($status, $controller->articleTranslationUploadImage($request, 1)->getStatusCode());
        }
    }
}
