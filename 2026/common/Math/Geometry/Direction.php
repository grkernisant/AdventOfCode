<?php

declare(strict_types= 1);
namespace Grk\Math\Geometry;

enum Direction:string {
    public const array OFFSET_NORTH = [0,-1];
    public const array OFFSET_EAST = [1,0];
    public const array OFFSET_SOUTH = [0,1];
    public const array OFFSET_WEST = [-1,0];
    public const array OFFSET_NORTH_EAST = [1,-1];
    public const array OFFSET_NORTH_WEST = [-1,-1];
    public const array OFFSET_SOUTH_EAST = [1,1];
    public const array OFFSET_SOUTH_WEST = [-1,1];

    case NORTH = 'n';
    case EAST = 'e';
    case SOUTH = 's';
    case WEST = 'w';

    case NORTH_EAST = 'ne';
    case NORTH_WEST = 'nw';
    case SOUTH_EAST = 'se';
    case SOUTH_WEST = 'sw';

    public function getOpposite(): Direction
    {
        return match ($this) {
            self::NORTH => self::SOUTH,
            self::NORTH_EAST => self::SOUTH_WEST,
            self::EAST => self::WEST,
            self::SOUTH_EAST => self::NORTH_WEST,
            self::SOUTH => self::NORTH,
            self::SOUTH_WEST => self::NORTH_EAST,
            self::WEST => self::EAST,
            self::NORTH_WEST => self::SOUTH_EAST,
        };
    }

    public function isHorizontal(): bool
    {
        return match($this) {
            Direction::EAST, Direction::WEST => true,
            default => false,
        };
    }

    public function isOrthogonal(): bool
    {
        return match($this) {
            Direction::NORTH, Direction::EAST, Direction::SOUTH,Direction::WEST => true,
            default => false,
        };
    }

    public function isVertical(): bool
    {
        return match($this) {
            Direction::NORTH, Direction::SOUTH => true,
            default => false,
        };
    }

    public static function getNormalisedVectorFrom(Direction|string $d): Vector2D {
        $d = $d instanceof Direction ? $d : Direction::from($d);
        return match($d) {
            Direction::NORTH => Vector2D::fromArray(self::OFFSET_NORTH),
            Direction::EAST => Vector2D::fromArray(self::OFFSET_EAST),
            Direction::SOUTH => Vector2D::fromArray(self::OFFSET_SOUTH),
            Direction::WEST => Vector2D::fromArray(self::OFFSET_WEST),
            Direction::NORTH_EAST => Vector2D::fromArray(self::OFFSET_NORTH_EAST),
            Direction::NORTH_WEST => Vector2D::fromArray(self::OFFSET_NORTH_WEST),
            Direction::SOUTH_EAST => Vector2D::fromArray(self::OFFSET_SOUTH_EAST),
            Direction::SOUTH_WEST => Vector2D::fromArray(self::OFFSET_SOUTH_WEST),
        };
    }

    public static function fromNormalisedVector(Vector2D|array $v): Direction {
        $v_ = $v instanceof Vector2D ? [$v->getX(), $v->getY()] : [...$v];
        $key = implode(',', $v_);
        return match($key) {
            "0,-1" => Direction::NORTH,
            "1,-1" => Direction::NORTH_EAST,
            "1,0" => Direction::EAST,
            "1,1" => Direction::SOUTH_EAST,
            "0,1" => Direction::SOUTH,
            "-1,1" => Direction::SOUTH_WEST,
            "-1,0" => Direction::WEST,
            "-1,-1" => Direction::NORTH_WEST,
            default => throw new \InvalidArgumentException("Invalid vector direction ($key)"),
        };
    }
}