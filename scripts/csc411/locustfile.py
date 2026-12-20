"""Authenticated CQMS read workload for the isolated local fixture."""

import json
import os
from urllib.parse import urlparse

from locust import HttpUser, between, task


class Cashier(HttpUser):
    wait_time = between(0.1, 0.3)

    def on_start(self):
        if urlparse(self.host).hostname != "127.0.0.1":
            raise ValueError("CQMS coursework workloads require 127.0.0.1")
        with open(os.environ["CQMS_LOCUST_COOKIE_FILE"], encoding="utf-8") as cookie_file:
            for cookie in json.load(cookie_file):
                self.client.cookies.set(cookie["name"], cookie["value"], path=cookie["path"])

    def check_page(self, route, expected):
        with self.client.get(route, allow_redirects=False, catch_response=True) as response:
            if response.status_code != 200 or expected not in response.text:
                response.failure(f"Expected an authenticated page for {route}")

    @task(2)
    def orders(self):
        self.check_page("/admin/orders", "Service orders")

    @task
    def today(self):
        self.check_page("/admin/dashboard", "Start a transaction")
