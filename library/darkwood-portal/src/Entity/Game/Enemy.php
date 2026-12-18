<?php

declare(strict_types=1);

namespace App\Entity\Game;

use App\Repository\Game\EnemyRepository;
use Darkwood\Bundle\DarkwoodBundle\Entity\Traits\TimestampTrait;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\HttpFoundation\File\File;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[Vich\Uploadable]
#[ORM\Entity(repositoryClass: EnemyRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Table(name: 'darkwood_portal_game_enemy')]
class Enemy
{
    use TimestampTrait;

    #[ORM\Column(type: Types::STRING, length: 255)]
    protected ?string $title = null;

    /**
     * @var File
     */
    #[Vich\UploadableField(mapping: 'enemies', fileNameProperty: 'imageName')]
    protected $image;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    protected ?string $imageName = null;

    /**
     * Players.
     *
     * @var Collection<Player>
     */
    #[ORM\OneToMany(targetEntity: Player::class, mappedBy: 'lastFight', cascade: ['persist', 'remove'])]
    protected Collection $lastFightPlayers;

    /**
     * Players.
     *
     * @var Collection<Player>
     */
    #[ORM\OneToMany(targetEntity: Player::class, mappedBy: 'maxFight', cascade: ['persist', 'remove'])]
    protected Collection $maxFightPlayers;

    /**
     * Players.
     *
     * @var Collection<Player>
     */
    #[ORM\OneToMany(targetEntity: Player::class, mappedBy: 'currentEnemy', cascade: ['persist', 'remove'])]
    protected Collection $currentEnemyPlayers;

    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private ?int $id = null;

    #[ORM\Column(name: 'gold', type: Types::INTEGER)]
    private ?int $gold = null;

    #[ORM\Column(name: 'xp', type: Types::INTEGER)]
    private ?int $xp = null;

    #[ORM\Column(name: 'life', type: Types::INTEGER)]
    private ?int $life = null;

    #[ORM\Column(name: 'armor', type: Types::INTEGER)]
    private ?int $armor = null;

    #[ORM\Column(name: 'damageMin', type: Types::INTEGER)]
    private ?int $damageMin = null;

    #[ORM\Column(name: 'damageMax', type: Types::INTEGER)]
    private ?int $damageMax = null;

    #[ORM\Column(name: 'hitLuck', type: Types::INTEGER)]
    private ?int $hitLuck = null;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->lastFightPlayers = new ArrayCollection();
        $this->maxFightPlayers = new ArrayCollection();
        $this->currentEnemyPlayers = new ArrayCollection();
    }

    /**
     * Get id.
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * Set gold.
     */
    public function setGold(?int $gold): void
    {
        $this->gold = $gold;
    }

    /**
     * Get gold.
     */
    public function getGold(): int
    {
        return $this->gold;
    }

    /**
     * Set xp.
     */
    public function setXp(?int $xp): void
    {
        $this->xp = $xp;
    }

    /**
     * Get xp.
     */
    public function getXp(): int
    {
        return $this->xp;
    }

    /**
     * Set life.
     */
    public function setLife(?int $life): void
    {
        $this->life = $life;
    }

    /**
     * Get life.
     */
    public function getLife(): int
    {
        return $this->life;
    }

    /**
     * Set armor.
     */
    public function setArmor(?int $armor): void
    {
        $this->armor = $armor;
    }

    /**
     * Get armor.
     */
    public function getArmor(): int
    {
        return $this->armor;
    }

    /**
     * Set damageMin.
     */
    public function setDamageMin(?int $damageMin): void
    {
        $this->damageMin = $damageMin;
    }

    /**
     * Get damageMin.
     */
    public function getDamageMin(): int
    {
        return $this->damageMin;
    }

    /**
     * Set damageMax.
     */
    public function setDamageMax(?int $damageMax): void
    {
        $this->damageMax = $damageMax;
    }

    /**
     * Get damageMax.
     */
    public function getDamageMax(): int
    {
        return $this->damageMax;
    }

    /**
     * Set hitLuck.
     */
    public function setHitLuck(?int $hitLuck): void
    {
        $this->hitLuck = $hitLuck;
    }

    /**
     * Get hitLuck.
     */
    public function getHitLuck(): int
    {
        return $this->hitLuck;
    }

    public function getImage(): mixed
    {
        return $this->image;
    }

    public function setImage(File $image): void
    {
        $this->image = $image;
        // doctrine listeners event
        $this->updated = new DateTimeImmutable('now');
    }

    public function getImageName(): ?string
    {
        return $this->imageName;
    }

    public function setImageName(?string $imageName): void
    {
        $this->imageName = $imageName;
    }

    /**
     * Set title.
     */
    public function setTitle(?string $title): void
    {
        $this->title = $title;
    }

    /**
     * Get title.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Add lastFightPlayer.
     */
    public function addLastFightPlayer(Player $lastFightPlayer): void
    {
        $this->lastFightPlayers[] = $lastFightPlayer;
    }

    /**
     * Remove lastFightPlayer.
     */
    public function removeLastFightPlayer(Player $lastFightPlayer): void
    {
        $this->lastFightPlayers->removeElement($lastFightPlayer);
    }

    /**
     * Get lastFightPlayers.
     *
     * @return Collection<int, Player>
     */
    public function getLastFightPlayers(): Collection
    {
        return $this->lastFightPlayers;
    }

    /**
     * Add maxFightPlayer.
     */
    public function addMaxFightPlayer(Player $maxFightPlayer): void
    {
        $this->maxFightPlayers[] = $maxFightPlayer;
    }

    /**
     * Remove maxFightPlayer.
     */
    public function removeMaxFightPlayer(Player $maxFightPlayer): void
    {
        $this->maxFightPlayers->removeElement($maxFightPlayer);
    }

    /**
     * Get maxFightPlayers.
     *
     * @return Collection<int, Player>
     */
    public function getMaxFightPlayers(): Collection
    {
        return $this->maxFightPlayers;
    }

    /**
     * Add currentEnemyPlayer.
     */
    public function addCurrentEnemyPlayer(Player $currentEnemyPlayer): void
    {
        $this->currentEnemyPlayers[] = $currentEnemyPlayer;
    }

    /**
     * Remove currentEnemyPlayer.
     */
    public function removeCurrentEnemyPlayer(Player $currentEnemyPlayer): void
    {
        $this->currentEnemyPlayers->removeElement($currentEnemyPlayer);
    }

    /**
     * Get currentEnemyPlayers.
     *
     * @return Collection<int, Player>
     */
    public function getCurrentEnemyPlayers(): Collection
    {
        return $this->currentEnemyPlayers;
    }
}
