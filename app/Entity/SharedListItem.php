<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;

#[Entity, Table('shared_list_items')]
#[Index(name: 'idx_shared_list_items_list_position', columns: ['list_id', 'position'])]
class SharedListItem
{
    #[Id, ManyToOne(targetEntity: SharedList::class, inversedBy: 'items'), JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SharedList $list;

    #[Id, ManyToOne(targetEntity: Show::class), JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Show $show;

    #[Column(type: 'integer')]
    private int $position;

    public function getList(): SharedList
    {
        return $this->list;
    }

    public function setList(SharedList $list): self
    {
        $this->list = $list;

        return $this;
    }

    public function getShow(): Show
    {
        return $this->show;
    }

    public function setShow(Show $show): self
    {
        $this->show = $show;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;

        return $this;
    }
}
