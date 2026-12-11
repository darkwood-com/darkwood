<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Contact;
use Darkwood\Bundle\DarkwoodBundle\Customer\Customers;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

#[AsEntityListener(event: Events::postLoad, entity: Contact::class)]
final readonly class ContactCustomerListener
{
    public function __construct(private Customers $customers) {}

    public function postLoad(Contact $contact): void
    {
        if (null !== $uid = $contact->getCustomerUid()) {
            $contact->setEmail($this->customers->email($uid));
        }
    }
}
