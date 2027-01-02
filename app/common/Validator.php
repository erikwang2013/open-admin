<?php
/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

declare(strict_types=1);

namespace app\common;

use Illuminate\Support\MessageBag;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Illuminate\Validation\Validator as IlluminateValidator;

/**
 * 参数校验入口
 * 直接基于 illuminate/validation，不依赖 webman/validation 插件（该插件要求 webman-framework 2.x / PHP 8.1+）
 */
class Validator
{
    /**
     * 内置兜底英文文案（Laravel 9 的 illuminate/translation 不带 lang 文件时使用）
     */
    private const FALLBACK_MESSAGES = [
        'required' => 'The :attribute field is required.',
        'string'   => 'The :attribute field must be a string.',
        'integer'  => 'The :attribute field must be an integer.',
        'array'    => 'The :attribute field must be an array.',
        'in'       => 'The selected :attribute is invalid.',
        'min'      => [
            'string'  => 'The :attribute field must be at least :min characters.',
            'array'   => 'The :attribute field must have at least :min items.',
            'numeric' => 'The :attribute field must be at least :min.',
        ],
        'max'      => [
            'string'  => 'The :attribute field must not be greater than :max characters.',
            'array'   => 'The :attribute field must not have more than :max items.',
            'numeric' => 'The :attribute field must not be greater than :max.',
        ],
    ];

    private static ?Factory $factory = null;

    private IlluminateValidator $validator;

    private function __construct(IlluminateValidator $validator)
    {
        $this->validator = $validator;
    }

    public static function make(array $data, array $rules, array $messages = [], array $attributes = []): self
    {
        return new self(self::factory()->make($data, $rules, $messages, $attributes));
    }

    public function fails(): bool
    {
        return $this->validator->fails();
    }

    public function errors(): MessageBag
    {
        return $this->validator->errors();
    }

    private static function factory(): Factory
    {
        if (self::$factory === null) {
            $loader = new ArrayLoader();
            // 优先使用 illuminate/translation 自带的英文校验文案，缺失时用内置兜底（Laravel 9）
            $messages = self::FALLBACK_MESSAGES;
            $langFile = dirname((new \ReflectionClass(Translator::class))->getFileName()) . '/lang/en/validation.php';
            if (is_file($langFile)) {
                $messages = array_replace_recursive($messages, require $langFile);
            }
            $loader->addMessages('en', 'validation', $messages);
            self::$factory = new Factory(new Translator($loader, 'en'));
        }
        return self::$factory;
    }
}
