import React from 'react';
import { Link } from '@inertiajs/react';

export default function Header() {
  return (
    <header className="header">
      <div className="logo">🚴 Pedal Pilot</div>
      <nav>
        <Link href="/" className="nav-link">Home</Link>
      </nav>
    </header>
  );
}