<?php

namespace App\Entity;

use App\Repository\SoignantRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Serializer\Attribute\Groups;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SoignantRepository::class)]
class Soignant
{
    #[Groups(['slot'])]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $nom;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $prenom;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $status;

    #[ORM\OneToMany(targetEntity: Slot::class, mappedBy: 'soignant')]
    private $slots;

    #[ORM\Column(type: 'integer', nullable: true)]
    private $priority;

    public function __construct()
    {
        $this->slots = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): self
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(?string $prenom): self
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getStatus(): ?bool
    {
        return $this->status;
    }

    public function setStatus(?bool $status): self
    {
        $this->status = $status;

        return $this;
    }

    /**
     * @return Collection|Slot[]
     */
    public function getSlots(): Collection
    {
        return $this->slots;
    }

    public function addSlot(Slot $slot): self
    {
        if (!$this->slots->contains($slot)) {
            $this->slots[] = $slot;
            $slot->setSoignant($this);
        }

        return $this;
    }

    public function removeSlot(Slot $slot): self
    {
        if ($this->slots->removeElement($slot)) {
            // set the owning side to null (unless already changed)
            if ($slot->getSoignant() === $this) {
                $slot->setSoignant(null);
            }
        }

        return $this;
    }

    /**
     * Generates the magic method
     * 
     */
    /**
     * Intitulé affiché (rôle, ex. « IDE », « Diététicienne »). Le texte est stocké dans « nom » ;
     * les anciennes fiches peuvent aussi avoir un « prenom » : on assemble les deux.
     */
    public function getLibelle(): string
    {
        return trim(trim((string) $this->prenom) . ' ' . trim((string) $this->nom));
    }

    public function setLibelle(string $libelle): self
    {
        $this->nom = trim($libelle);
        $this->prenom = null;

        return $this;
    }

    public function __toString(): string
    {
        return $this->getLibelle();
    }

    public function getPriority(): ?int
    {
        return $this->priority;
    }

    public function setPriority(?int $priority): self
    {
        $this->priority = $priority;

        return $this;
    }
}
