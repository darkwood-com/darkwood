package main

import "testing"

func TestSeed(t *testing.T) {
	if cpu(1) != 48288 {
		t.Fatal("seed")
	}
}
